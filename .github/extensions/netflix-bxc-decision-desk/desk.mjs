import { fail } from './storage.mjs';
import { loadDesk, postComment, repositoryName } from './sources.mjs';

const kindOrder = ['decision', 'questions', 'awaiting', 'blocked'];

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
                const last = thread.messages.at(-1);
                return { ...item, thread, awaitingAgent: last?.role === 'owner' && (!thread.final || thread.final.at < last.at) };
            })
            .sort((a, b) => kindOrder.indexOf(a.kind) - kindOrder.indexOf(b.kind) || (a.number ?? 1e9) - (b.number ?? 1e9) || a.key.localeCompare(b.key));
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
        async postFinal(input) {
            const item = await itemFor(input?.itemKey);
            await store.recordFinal(input, (text) => item.postTarget === null
                ? null
                : postComment(runner, repository, item.postTarget, text));
            return view();
        },
    };
}
