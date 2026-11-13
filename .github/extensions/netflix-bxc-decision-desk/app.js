const kinds = {
    decision: 'Decision',
    questions: 'Open questions',
    awaiting: 'Approval',
    blocked: 'Blocked',
};

const steps = {
    owner: 'Needs you',
    research: 'Research team',
    agent: 'Agent',
    dependencies: 'Waiting on other work',
    settled: 'Settled',
};

const settable = { owner: 'You', agent: 'Agent', research: 'Research team', settled: 'Settled' };

const state = { desk: null, filter: 'all', selected: null, drafts: new Map(), confirming: null, busy: false };
const $ = (id) => document.getElementById(id);

const content = (children) => children.flat(Infinity).filter((child) => child !== null && child !== undefined && child !== false);

function el(tag, attributes = {}, ...children) {
    const node = document.createElement(tag);
    for (const [name, value] of Object.entries(attributes)) {
        if (value === null || value === undefined || value === false) {
            continue;
        }
        if (name === 'class') {
            node.className = value;
        } else if (name.startsWith('on')) {
            node.addEventListener(name.slice(2), value);
        } else {
            node.setAttribute(name, value === true ? '' : value);
        }
    }
    node.append(...content(children));
    return node;
}

function say(message) {
    $('status').textContent = message;
}

async function api(path, input) {
    const response = await fetch(path, input === undefined ? {} : {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(input),
    });
    const body = await response.json();
    if (!response.ok) {
        throw new Error(body.error || `Request failed (${response.status}).`);
    }
    return body;
}

const label = (item) => (item.number ? `#${item.number} ` : '') + item.title;
const time = (iso) => new Date(iso).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });

function issueLinks(heading, links) {
    if (!links.length) {
        return null;
    }
    return el('p', { class: 'links' }, el('span', { class: 'muted' }, `${heading}: `),
        links.map((link, index) => [index ? ', ' : '', el('a', { href: link.url, target: '_blank', rel: 'noopener' }, `#${link.number}`, el('span', { class: 'visually-hidden' }, ` ${link.title}`))]));
}

function renderFilters() {
    const counts = Object.fromEntries(Object.keys(steps).map((step) => [step, state.desk.items.filter((item) => item.next === step).length]));
    const options = [['all', 'All', state.desk.items.length], ...Object.entries(steps).map(([step, name]) => [step, name, counts[step]])];
    $('filters').replaceChildren(...options.map(([value, name, count]) => el('button', {
        type: 'button',
        'aria-pressed': String(state.filter === value),
        onclick: () => { state.filter = value; render(); },
    }, `${name} `, el('span', { class: 'count' }, String(count)))));
}

function renderList() {
    const items = state.desk.items.filter((item) => state.filter === 'all' || item.next === state.filter);
    if (!items.length) {
        $('list').replaceChildren(el('li', { class: 'muted empty' }, 'Nothing here.'));
        return;
    }
    let lastStep = null;
    $('list').replaceChildren(...content(items.flatMap((item) => {
        const nodes = [];
        if (item.next !== lastStep) {
            lastStep = item.next;
            nodes.push(el('li', { class: 'group' }, steps[item.next]));
        }
        const flags = [
            el('span', { class: 'flag' }, kinds[item.kind]),
            item.awaitingAgent ? el('span', { class: 'flag waiting', title: 'Waiting for the agent to reply' }, 'Awaiting reply') : null,
            item.thread.final ? el('span', { class: 'flag done' }, item.thread.final.url ? 'Answer posted' : 'Answer recorded') : null,
            !item.thread.final && item.thread.messages.length ? el('span', { class: 'flag' }, `${item.thread.messages.length} note${item.thread.messages.length === 1 ? '' : 's'}`) : null,
        ];
        nodes.push(el('li', {}, el('button', {
            type: 'button',
            class: 'item',
            'aria-current': state.selected === item.key ? 'true' : null,
            onclick: () => select(item.key),
        }, el('span', { class: 'item-title' }, label(item)), el('span', { class: 'flags' }, flags))));
        return nodes;
    })));
}

function renderStanding(item) {
    const status = item.thread.status;
    const derived = item.next === 'agent' && (!status || status.next !== 'agent')
        ? 'You added to this after it was last updated, so the agent acts next.'
        : item.next === 'dependencies' ? 'Nobody can act until the issues it is blocked by are done.' : null;
    return el('section', { class: `standing next-${item.next}`, 'aria-label': 'Where this stands' },
        el('p', { class: 'standing-next' }, el('span', { class: 'muted' }, 'Next step: '), settable[item.next] ?? steps[item.next]),
        derived ? el('p', { class: 'muted small' }, derived) : null,
        status?.note ? el('p', { class: 'text' }, status.note) : null,
        status ? el('p', { class: 'meta' }, `Updated by ${status.by === 'owner' ? 'you' : 'the agent'} · ${time(status.at)}`) : null,
        el('div', { class: 'actions', role: 'group', 'aria-label': 'Set next step' },
            el('span', { class: 'muted small' }, 'Hand to:'),
            Object.entries(settable).map(([next, name]) => el('button', {
                type: 'button',
                'aria-pressed': String(item.next === next),
                disabled: state.busy,
                onclick: () => setNext(item, next),
            }, name))));
}

async function setNext(item, next) {
    state.busy = true;
    renderDetail();
    try {
        state.desk = await api('/api/status', { itemKey: item.key, next });
        say(`Next step: ${settable[next]}.`);
    } catch (error) {
        say(error.message);
    } finally {
        state.busy = false;
        render();
    }
}

function renderThread(item) {
    const messages = item.thread.messages.map((message) => el('li', { class: `message ${message.role}` },
        el('p', { class: 'meta' }, message.role === 'owner' ? 'You' : 'Agent', ' · ', time(message.at)),
        el('p', { class: 'text' }, message.text)));
    const final = item.thread.final ? el('section', { class: 'final', 'aria-label': 'Final answer' },
        el('h3', {}, item.thread.final.url ? 'Final answer posted' : 'Final answer recorded'),
        el('p', { class: 'text' }, item.thread.final.text),
        el('p', { class: 'meta' }, time(item.thread.final.at), item.thread.final.url
            ? [' · ', el('a', { href: item.thread.final.url, target: '_blank', rel: 'noopener' }, 'View on GitHub')] : ' · Kept on the desk for the agent to act on')) : null;
    return [
        el('h3', {}, 'Discussion'),
        el('p', { class: 'muted small' }, 'Private to this desk. Nothing here is posted to GitHub unless you post a final answer.'),
        messages.length ? el('ol', { class: 'thread' }, messages) : el('p', { class: 'muted' }, 'No discussion yet.'),
        final,
    ];
}

function renderComposer(item) {
    const id = `compose-${item.key}`;
    const textarea = el('textarea', { id, rows: '6', maxlength: '8000' });
    textarea.value = state.drafts.get(item.key) ?? '';
    textarea.addEventListener('input', () => {
        state.drafts.set(item.key, textarea.value);
        if (state.confirming === item.key) {
            state.confirming = null;
            renderDetail();
        }
    });
    const confirming = state.confirming === item.key;
    const target = item.postTarget ? `#${item.postTarget}` : null;
    const finalLabel = confirming
        ? (target ? `Confirm: post to ${target} on GitHub` : 'Confirm: record final answer')
        : (target ? `Post final answer to ${target}` : 'Record final answer');
    return el('section', { class: 'composer', 'aria-label': 'Respond' },
        el('label', { for: id }, 'Your note or answer'),
        textarea,
        el('div', { class: 'actions' },
            el('button', { type: 'button', disabled: state.busy, onclick: () => send(item, textarea.value, 'message') }, 'Add to discussion'),
            el('button', { type: 'button', class: confirming ? 'primary confirm' : 'primary', disabled: state.busy, onclick: () => send(item, textarea.value, 'final') }, finalLabel),
            confirming ? el('button', { type: 'button', onclick: () => { state.confirming = null; renderDetail(); } }, 'Cancel') : null),
        el('p', { class: 'muted small' }, target
            ? `Discussion stays here. Only the final answer is posted as a comment on ${target}, under your GitHub account.`
            : 'This item has no GitHub issue. The final answer stays on the desk so the agent can act on it.'));
}

function renderDetail() {
    const item = state.desk.items.find((candidate) => candidate.key === state.selected);
    if (!item) {
        $('detail').replaceChildren(el('p', { class: 'muted' }, state.desk.items.length ? 'Choose an item.' : 'Nothing needs your input right now.'));
        return;
    }
    const body = item.bodyHtml ? el('div', { class: 'body' }) : null;
    if (body) {
        // GitHub sanitizes bodyHTML; the page CSP also blocks scripts.
        body.innerHTML = item.bodyHtml;
        body.querySelectorAll('a').forEach((anchor) => { anchor.target = '_blank'; anchor.rel = 'noopener'; });
        body.querySelectorAll('input').forEach((input) => { input.disabled = true; });
    }
    $('detail').replaceChildren(...content([
        el('p', { class: 'kind' }, kinds[item.kind], item.milestone ? ` · ${item.milestone}` : ''),
        el('h2', {}, item.url ? el('a', { href: item.url, target: '_blank', rel: 'noopener' }, label(item)) : label(item)),
        renderStanding(item),
        issueLinks('Blocked by', item.blockers),
        issueLinks('Blocks', item.blocking),
        item.questions.length ? [el('h3', {}, 'Open questions'), el('ol', { class: 'questions' }, item.questions.map((question) => el('li', {}, question)))] : null,
        item.detail ? el('pre', { class: 'detail-text' }, item.detail) : null,
        body,
        renderThread(item),
        renderComposer(item),
    ]));
}

function render() {
    $('repository').textContent = state.desk.repository;
    $('fetched').textContent = `GitHub read ${time(state.desk.fetchedAt)}`;
    $('warnings').replaceChildren(...state.desk.warnings.map((warning) => el('li', {}, warning)));
    renderFilters();
    renderList();
    renderDetail();
}

function select(key) {
    state.selected = key;
    state.confirming = null;
    renderList();
    renderDetail();
    $('detail').focus();
}

async function send(item, text, kind) {
    if (!text.trim()) {
        say('Write something first.');
        return;
    }
    if (kind === 'final' && state.confirming !== item.key) {
        state.confirming = item.key;
        renderDetail();
        say(item.postTarget ? `Press again to post to #${item.postTarget}.` : 'Press again to record the final answer.');
        return;
    }
    state.busy = true;
    renderDetail();
    say(kind === 'final' ? 'Saving final answer…' : 'Saving…');
    try {
        state.desk = await api(kind === 'final' ? '/api/final' : '/api/message', { itemKey: item.key, text });
        state.drafts.delete(item.key);
        state.confirming = null;
        say(kind === 'final' ? (item.postTarget ? `Posted to #${item.postTarget}.` : 'Final answer recorded.') : 'Added to discussion.');
    } catch (error) {
        say(error.message);
    } finally {
        state.busy = false;
        render();
    }
}

async function load(path = '/api/desk', input) {
    try {
        state.desk = await api(path, input);
        if (!state.selected || !state.desk.items.some((item) => item.key === state.selected)) {
            state.selected = state.desk.items[0]?.key ?? null;
        }
        render();
        return true;
    } catch (error) {
        say(error.message);
        return false;
    }
}

$('refresh').addEventListener('click', async () => {
    $('refresh').disabled = true;
    say('Reading GitHub…');
    if (await load('/api/refresh', {})) {
        say('Up to date.');
    }
    $('refresh').disabled = false;
});

// Picks up agent replies without disturbing an answer being typed.
setInterval(async () => {
    if (!state.desk || state.busy || document.hidden) {
        return;
    }
    try {
        const { revision } = await api('/api/revision');
        if (revision !== state.desk.revision) {
            const focused = document.activeElement?.id;
            await load();
            if (focused) {
                document.getElementById(focused)?.focus();
            }
            say('New discussion activity.');
        }
    } catch {
        // The next poll retries.
    }
}, 4000);

load();
