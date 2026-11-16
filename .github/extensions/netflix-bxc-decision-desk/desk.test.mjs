import assert from 'node:assert/strict';
import { mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { awaitingAgentFor, createDesk, nextStepFor } from './desk.mjs';
import { buildIssueItems, openQuestions } from './sources.mjs';
import { createStore } from './storage.mjs';

async function directory(t) {
    const path = await mkdtemp(join(tmpdir(), 'decision-desk-test-'));
    t.after(() => rm(path, { recursive: true, force: true }));
    return path;
}

function issue(number, { labels = [], body = '', blockedBy = [], blocking = [] } = {}) {
    return {
        number,
        title: `Issue ${number}`,
        url: `https://example.test/${number}`,
        body,
        bodyHTML: `<p>${number}</p>`,
        labels: { nodes: labels.map((name) => ({ name })) },
        milestone: null,
        blockedBy: { nodes: blockedBy },
        blocking: { nodes: blocking },
    };
}

test('open questions are read from their section only', () => {
    const body = '## Scope\n\n- not a question\n\n## Open questions\n\n- Access model\n* Refresh model\n\nTrailing prose.\n\n## Next\n\n- not a question';
    assert.deepEqual(openQuestions(body), ['Access model', 'Refresh model']);
    assert.deepEqual(openQuestions('## Scope\n- nothing'), []);
});

test('issues are classified as decisions, open questions or blocked, and epics and unblocked issues are left off the desk', () => {
    const open = { number: 3, title: 'Blocker', url: 'u', state: 'OPEN' };
    const closed = { number: 9, title: 'Done', url: 'u', state: 'CLOSED' };
    const items = buildIssueItems([
        issue(2, { labels: ['epic', 'decision'] }),
        issue(3, { labels: ['decision'], blockedBy: [open], blocking: [open, closed] }),
        issue(51, { labels: ['epic'], body: '## Open questions\n- Access model' }),
        issue(24, { blockedBy: [open, closed] }),
        issue(25, { blockedBy: [closed] }),
        issue(26),
    ]);

    assert.deepEqual(items.map((item) => [item.key, item.kind]), [['issue:3', 'decision'], ['issue:51', 'questions'], ['issue:24', 'blocked']]);
    assert.deepEqual(items[0].blocking.map((link) => link.number), [3]);
    assert.equal(items[0].bodyHtml, '<p>3</p>');
    assert.equal(items[1].bodyHtml, null);
    assert.deepEqual(items[2].blockers.map((link) => link.number), [3]);
});

test('discussion is stored privately per repository and survives a new store', async (t) => {
    const path = await directory(t);
    await createStore('owner/one', path).addMessage({ itemKey: 'issue:3', text: ' Why one timestamp? ' }, 'owner');
    await createStore('owner/one', path).addMessage({ itemKey: 'issue:3', text: 'Because the dead air is fixed.' }, 'agent');

    const state = await createStore('owner/one', path).read();
    assert.deepEqual(state.threads['issue:3'].messages.map((message) => [message.role, message.text]),
        [['owner', 'Why one timestamp?'], ['agent', 'Because the dead air is fixed.']]);
    assert.equal(state.revision, 2);
    assert.deepEqual((await createStore('owner/two', path).read()).threads, {});
});

test('invalid item keys and empty text are rejected', async (t) => {
    const store = createStore('owner/one', await directory(t));
    await assert.rejects(store.addMessage({ itemKey: '../escape', text: 'x' }, 'owner'), { code: 'invalid_input' });
    await assert.rejects(store.addMessage({ itemKey: 'issue:3', text: '   ' }, 'owner'), { code: 'invalid_input' });
});

test('a final answer is posted once and a failed post records nothing', async (t) => {
    const store = createStore('owner/one', await directory(t));
    const posts = [];

    await assert.rejects(store.recordFinal({ itemKey: 'issue:3', text: 'Approve.' }, async () => { throw new Error('offline'); }), /offline/);
    assert.deepEqual((await store.read()).threads, {});

    await store.recordFinal({ itemKey: 'issue:3', text: 'Approve.' }, async (text) => { posts.push(text); return 'https://example.test/c/1'; });
    await assert.rejects(store.recordFinal({ itemKey: 'issue:3', text: 'Approve.' }, async (text) => { posts.push(text); return 'x'; }), { code: 'already_posted' });

    assert.deepEqual(posts, ['Approve.']);
    assert.equal((await store.read()).threads['issue:3'].final.url, 'https://example.test/c/1');
});

test('an earlier final answer cannot be posted again after a newer one replaces it', async (t) => {
    const store = createStore('owner/one', await directory(t));
    const posts = [];
    const post = async (text) => { posts.push(text); return `https://example.test/c/${posts.length}`; };

    await store.recordFinal({ itemKey: 'issue:3', text: 'Option A.' }, post);
    await store.recordFinal({ itemKey: 'issue:3', text: 'Option B.' }, post);
    await assert.rejects(store.recordFinal({ itemKey: 'issue:3', text: 'Option A.' }, post), { code: 'already_posted', message: /c\/1/ });

    assert.deepEqual(posts, ['Option A.', 'Option B.']);
    const thread = (await store.read()).threads['issue:3'];
    assert.equal(thread.final.text, 'Option B.');
    assert.deepEqual(thread.earlier.map((final) => final.text), ['Option A.']);
});

test('threads saved without answer history still load', async (t) => {
    const store = createStore('owner/one', await directory(t));
    await writeFile(store.path, JSON.stringify({ format: 'netflix-bxc-decision-desk', version: 1, repository: 'owner/one', revision: 1,
        threads: { 'issue:3': { messages: [], final: { text: 'Option A.', at: '2026-11-13T00:00:00.000Z', url: null } } } }));

    await assert.rejects(store.recordFinal({ itemKey: 'issue:3', text: 'Option A.' }, async () => 'x'), { code: 'already_posted' });
    assert.deepEqual((await store.read()).threads['issue:3'].earlier, []);
});

test('corrupt saved discussion is reported and never overwritten', async (t) => {
    const path = await directory(t);
    const store = createStore('owner/one', path);
    await writeFile(store.path, '{"format":"something-else"}');

    await assert.rejects(store.addMessage({ itemKey: 'issue:3', text: 'Hi' }, 'owner'), { code: 'storage_corrupt' });
    assert.equal(await readFile(store.path, 'utf8'), '{"format":"something-else"}');
});

test('the next step defaults from the item, follows an explicit status, and returns to the agent after later owner activity', async (t) => {
    const store = createStore('owner/one', await directory(t));
    const thread = async () => (await store.read()).threads['issue:3'];
    const decision = { kind: 'decision' };

    assert.equal(nextStepFor(decision, { messages: [], final: null }), 'owner');
    assert.equal(nextStepFor({ kind: 'blocked' }, { messages: [], final: null }), 'dependencies');

    await store.setStatus({ itemKey: 'issue:3', next: 'research', note: 'Waiting on the Content list.' }, 'agent');
    assert.equal(nextStepFor(decision, await thread()), 'research');

    await store.setStatus({ itemKey: 'issue:3', next: 'owner' }, 'owner');
    assert.deepEqual([(await thread()).status.next, (await thread()).status.note], ['owner', 'Waiting on the Content list.']);

    await new Promise((resolve) => setTimeout(resolve, 2));
    await store.addMessage({ itemKey: 'issue:3', text: 'List attached.' }, 'owner');
    assert.equal(nextStepFor(decision, await thread()), 'agent');

    await assert.rejects(store.setStatus({ itemKey: 'issue:3', next: 'dependencies', note: 'x' }, 'agent'), { code: 'invalid_input' });
});

test('a final answer waits for the agent until a later agent reply or status change', () => {
    const final = { text: 'Use a timer.', at: '2026-11-16T10:00:00.000Z', url: null };
    const ownerNote = { role: 'owner', text: 'Timer?', at: '2026-11-16T09:00:00.000Z' };

    assert.equal(awaitingAgentFor({ messages: [], final: null }), false);
    assert.equal(awaitingAgentFor({ messages: [ownerNote], final }), true);
    assert.equal(awaitingAgentFor({ messages: [ownerNote, { role: 'agent', text: 'Done.', at: '2026-11-16T11:00:00.000Z' }], final }), false);
    assert.equal(awaitingAgentFor({ messages: [], final, status: { next: 'settled', note: 'Closed.', at: '2026-11-16T11:00:00.000Z' } }), false);
    assert.equal(awaitingAgentFor({ messages: [], final, status: { next: 'owner', note: 'Earlier.', at: '2026-11-16T08:00:00.000Z' } }), true);
});

test('owner notes wait for an agent reply, and only issue answers are posted to GitHub', async (t) => {
    const path = await directory(t);
    const comments = [];
    const runner = {
        async gh(args, input) {
            if (args[0] === 'repo') return 'owner/one\n';
            if (args[0] === 'api' && args[1] === 'graphql') {
                return JSON.stringify({ data: { repository: {
                    issues: { pageInfo: { hasNextPage: false }, nodes: [issue(5, { labels: ['decision'] })] },
                    pullRequests: { nodes: [] },
                } } });
            }
            comments.push([args[3], JSON.parse(input).body]);
            return JSON.stringify({ html_url: 'https://example.test/c/9' });
        },
        async git(args) {
            if (args[0] === 'for-each-ref') return args[2].includes('upstream') ? 'feat/x\t\t\n' : 'feat/x\n';
            if (args[0] === 'log') return 'abc1234 Add thing\n';
            throw Object.assign(new Error('no match'), { exitCode: 1 });
        },
    };
    const desk = createDesk({ runner, createStore: (repository) => createStore(repository, path) });
    const find = (view, key) => view.items.find((item) => item.key === key);

    assert.equal(find(await desk.addMessage({ itemKey: 'issue:5', text: 'Timer or full episode?' }, 'owner'), 'issue:5').awaitingAgent, true);
    assert.equal(find(await desk.addMessage({ itemKey: 'issue:5', text: 'Either works with the same redirect.' }, 'agent'), 'issue:5').awaitingAgent, false);

    const posted = find(await desk.postFinal({ itemKey: 'issue:5', text: 'Use a timer.' }), 'issue:5');
    const recorded = find(await desk.postFinal({ itemKey: 'branch:feat/x', text: 'Push it.' }), 'branch:feat/x');

    assert.deepEqual(comments, [['repos/owner/one/issues/5/comments', 'Use a timer.']]);
    assert.equal(posted.thread.final.url, 'https://example.test/c/9');
    assert.equal(recorded.thread.final.url, null);
    await assert.rejects(desk.addMessage({ itemKey: 'issue:99', text: 'Hi' }, 'owner'), { code: 'unknown_item' });
});
