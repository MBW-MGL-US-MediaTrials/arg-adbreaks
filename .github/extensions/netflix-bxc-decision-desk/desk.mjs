import { fail } from './storage.mjs';
import { loadDesk, postComment, repositoryName } from './sources.mjs';

const nextOrder = ['owner', 'research', 'agent', 'dependencies', 'settled'];

function latestOwnerActivity(thread) {
    return [...thread.messages.filter((message) => message.role === 'owner').map((message) => message.at), thread.final?.at]
        .filter(Boolean).sort().at(-1);
}

// An owner note or final answer waits for the agent until a later agent reply or status change.
export function awaitingAgentFor(thread) {
    const ownerActivity = latestOwnerActivity(thread);
    const agentActivity = [...thread.messages.filter((message) => message.role === 'agent').map((message) => message.at), thread.status?.at]
        .filter(Boolean).sort().at(-1);
    return Boolean(ownerActivity) && (!agentActivity || ownerActivity > agentActivity);
}

// Owner activity after the last status change always hands the item to the agent; otherwise an explicit status wins.
export function nextStepFor(item, thread) {
    const ownerActivity = latestOwnerActivity(thread);
    if (ownerActivity && (!thread.status || ownerActivity > thread.status.at)) {
        return 'agent';
    }
    if (thread.status) {
        return thread.status.next;
    }
    return item.kind === 'blocked' ? 'dependencies' : 'owner';
}

export function createDesk({ runner, createStore }) {
    let repository;
    let store;
    let snapshot;

    async function ensure() {
        if (!store) {
            repository = await repositoryName(runner);
            store = createStore(repository);
        }
    }

    async function refresh() {
        await ensure();
        snapshot = await loadDesk(runner, repository);
        return view();
    }

    async function view() {
        await ensure();
        if (!snapshot) {
            snapshot = await loadDesk(runner, repository);
        }
        const state = await store.read();
        const items = snapshot.items
            .map((item) => {
                const thread = state.threads[item.key] ?? { messages: [], final: null, earlier: [] };
                return {
                    ...item,
                    thread,
                    next: nextStepFor(item, thread),
                    awaitingAgent: awaitingAgentFor(thread),
                };
            })
            .sort((a, b) => nextOrder.indexOf(a.next) - nextOrder.indexOf(b.next) || (a.number ?? 1e9) - (b.number ?? 1e9) || a.key.localeCompare(b.key));
        return { repository, fetchedAt: snapshot.fetchedAt, warnings: snapshot.warnings, revision: state.revision, items };
    }

    async function itemFor(itemKey) {
        await view();
        const item = snapshot.items.find((candidate) => candidate.key === itemKey);
        if (!item) {
            fail('unknown_item', `${itemKey} is not on the desk. Refresh if it was just created.`);
        }
        return item;
    }

    return {
        view,
        refresh,
        async revision() {
            await ensure();
            return (await store.read()).revision;
        },
        async addMessage(input, role) {
            await itemFor(input?.itemKey);
            await store.addMessage(input, role);
            return view();
        },
        async setStatus(input, by) {
            await itemFor(input?.itemKey);
            await store.setStatus(input, by);
            return view();
        },
        async postFinal(input) {
            const item = await itemFor(input?.itemKey);
            await store.recordFinal(input, (text) => item.postTarget === null
                ? null
                : postComment(runner, repository, item.postTarget, text));
            return view();
        },
    };
}
