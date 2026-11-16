import { execFile } from 'node:child_process';
import { access } from 'node:fs/promises';
import { homedir } from 'node:os';
import { join } from 'node:path';

const issueQuery = `query($owner: String!, $name: String!) {
  repository(owner: $owner, name: $name) {
    issues(states: OPEN, first: 100, orderBy: {field: CREATED_AT, direction: ASC}) {
      pageInfo { hasNextPage }
      nodes {
        number title url body bodyHTML
        labels(first: 20) { nodes { name } }
        milestone { title }
        blockedBy(first: 20) { nodes { number title url state } }
        blocking(first: 50) { nodes { number title url state } }
      }
    }
    pullRequests(states: OPEN, first: 50) {
      nodes { number title url isDraft reviewDecision headRefName }
    }
  }
}`;

function fail(code, message) {
    throw Object.assign(new Error(message), { code });
}

let ghPath;

// Hosts may start extensions without the user's shell PATH, so look in the usual install locations first.
async function resolveGh() {
    if (ghPath) {
        return ghPath;
    }
    for (const candidate of [join(homedir(), '.local/bin/gh'), '/opt/homebrew/bin/gh', '/usr/local/bin/gh', '/usr/bin/gh']) {
        try {
            await access(candidate);
            return (ghPath = candidate);
        } catch {
            // Try the next location.
        }
    }
    return (ghPath = 'gh');
}

export function createRunner(cwd) {
    const run = (file, args, input) => new Promise((resolve, reject) => {
        const child = execFile(file, args, { cwd, maxBuffer: 32 * 1024 * 1024, timeout: 60_000 }, (error, stdout, stderr) => {
            if (error) {
                const reason = error.code === 'ENOENT' ? `${file} is not installed or not on PATH.` : (stderr || error.message).trim();
                return reject(Object.assign(new Error(`${file.split('/').pop()} ${args[0]} failed: ${reason}`), {
                    code: 'source_failed',
                    exitCode: typeof error.code === 'number' ? error.code : null,
                }));
            }
            resolve(stdout);
        });
        if (input !== undefined) {
            child.stdin.end(input);
        }
    });
    return {
        gh: async (args, input) => run(await resolveGh(), args, input),
        git: (args) => run('git', args),
    };
}

export function openQuestions(body) {
    const lines = (body || '').split(/\r?\n/);
    const start = lines.findIndex((line) => /^##\s+Open questions\s*$/i.test(line));
    if (start === -1) {
        return [];
    }
    const questions = [];
    for (const line of lines.slice(start + 1)) {
        if (/^#{1,2}\s/.test(line)) {
            break;
        }
        const match = line.match(/^\s*[-*]\s+(?:\[ \]\s+)?(.+)$/);
        if (match) {
            questions.push(match[1].trim());
        }
    }
    return questions;
}

const link = ({ number, title, url }) => ({ number, title, url });

function item(fields) {
    return { url: null, number: null, milestone: null, bodyHtml: null, detail: null, questions: [], blockers: [], blocking: [], postTarget: null, ...fields };
}

export function buildIssueItems(issues) {
    const items = [];
    for (const issue of issues) {
        const labels = issue.labels.nodes.map((label) => label.name);
        const blockers = issue.blockedBy.nodes.filter((node) => node.state === 'OPEN').map(link);
        const questions = openQuestions(issue.body);
        const kind = labels.includes('decision') && !labels.includes('epic') ? 'decision'
            : questions.length > 0 ? 'questions'
                : blockers.length > 0 ? 'blocked' : null;
        if (!kind) {
            continue;
        }
        items.push(item({
            key: `issue:${issue.number}`,
            kind,
            number: issue.number,
            title: issue.title,
            url: issue.url,
            milestone: issue.milestone?.title ?? null,
            bodyHtml: kind === 'decision' ? issue.bodyHTML : null,
            questions,
            blockers,
            blocking: issue.blocking.nodes.filter((node) => node.state === 'OPEN').map(link),
            postTarget: issue.number,
        }));
    }
    return items;
}

export function buildPullRequestItems(pullRequests) {
    return pullRequests.map((pr) => item({
        key: `pr:${pr.number}`,
        kind: 'awaiting',
        number: pr.number,
        title: pr.title,
        url: pr.url,
        detail: `${pr.isDraft ? 'Draft pull request' : 'Pull request'} from ${pr.headRefName}`
            + `${pr.reviewDecision ? ` (${pr.reviewDecision.toLowerCase().replaceAll('_', ' ')})` : ''}. Waiting on your review or merge.`,
        postTarget: pr.number,
    }));
}

async function branchItems(runner, branchesWithPullRequests) {
    const refs = (await runner.git(['for-each-ref', 'refs/heads', '--format=%(refname:short)%09%(upstream:short)%09%(upstream:track)'])).trim();
    const items = [];
    for (const line of refs ? refs.split('\n') : []) {
        const [name, upstream, track] = line.split('\t');
        if (name === 'main' || branchesWithPullRequests.has(name)) {
            continue;
        }
        const unpushed = !upstream || track === '[gone]';
        if (!unpushed && !/ahead \d+/.test(track)) {
            continue;
        }
        const log = (await runner.git(['log', '--format=%h %s', `${unpushed ? 'origin/main' : upstream}..${name}`])).trim();
        if (!log) {
            continue;
        }
        const commits = log.split('\n');
        items.push(item({
            key: `branch:${name}`,
            kind: 'awaiting',
            title: `Branch ${name}: ${commits.length} unpushed commit${commits.length === 1 ? '' : 's'}`,
            detail: `Waiting on your go-ahead to push and open a pull request.\n${commits.join('\n')}`,
        }));
    }
    return items;
}

async function proposedDecisionItems(runner) {
    const branches = (await runner.git(['for-each-ref', 'refs/heads', '--format=%(refname:short)'])).trim().split('\n').filter(Boolean);
    let output = '';
    try {
        output = await runner.git(['grep', '-l', '-e', '^- Status: Proposed', ...branches, '--', 'docs/decisions/*.md']);
    } catch (error) {
        // git grep exits with 1 when nothing matches.
        if (error.exitCode !== 1) {
            throw error;
        }
    }
    const found = new Map();
    for (const line of output.trim().split('\n').filter(Boolean)) {
        const [branch, path] = line.split(/:(.+)/);
        const file = path.split('/').pop().replace(/\.md$/, '');
        if (!file.startsWith('0000-')) {
            found.set(file, [...(found.get(file) ?? []), branch]);
        }
    }
    return [...found].sort().map(([file, onBranches]) => item({
        key: `adr:${file}`,
        kind: 'awaiting',
        title: `Decision record ${file} is Proposed`,
        detail: `Waiting on your approval to mark it Accepted. Found on: ${onBranches.join(', ')}.`,
    }));
}

export async function repositoryName(runner) {
    return (await runner.gh(['repo', 'view', '--json', 'nameWithOwner', '-q', '.nameWithOwner'])).trim();
}

export async function loadDesk(runner, repository) {
    const [owner, name] = repository.split('/');
    const response = JSON.parse(await runner.gh(['api', 'graphql', '-f', `query=${issueQuery}`, '-F', `owner=${owner}`, '-F', `name=${name}`]));
    if (response.errors?.length) {
        fail('source_failed', `GitHub returned: ${response.errors.map((error) => error.message).join('; ')}`);
    }
    const { issues, pullRequests } = response.data.repository;
    const warnings = issues.pageInfo.hasNextPage ? ['More than 100 open issues; only the oldest 100 were checked.'] : [];
    const local = [];
    try {
        local.push(
            ...await branchItems(runner, new Set(pullRequests.nodes.map((pr) => pr.headRefName))),
            ...await proposedDecisionItems(runner),
        );
    } catch (error) {
        warnings.push(`Local branch and decision-record checks failed: ${error.message}`);
    }
    return {
        repository,
        fetchedAt: new Date().toISOString(),
        warnings,
        items: [...buildIssueItems(issues.nodes), ...buildPullRequestItems(pullRequests.nodes), ...local],
    };
}

export async function postComment(runner, repository, number, body) {
    const response = JSON.parse(await runner.gh(
        ['api', '--method', 'POST', `repos/${repository}/issues/${number}/comments`, '--input', '-'],
        JSON.stringify({ body }),
    ));
    return response.html_url;
}
