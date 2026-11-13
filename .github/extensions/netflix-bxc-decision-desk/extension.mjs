import { createCanvas, CanvasError, joinSession } from '@github/copilot-sdk/extension';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createDesk } from './desk.mjs';
import { startServer } from './server.mjs';
import { createRunner } from './sources.mjs';
import { createStore, nextSteps } from './storage.mjs';

const canvasId = 'netflix-bxc-decision-desk';
const home = process.env.COPILOT_HOME || join(homedir(), '.copilot');
const dataDirectory = join(home, 'extension-data', canvasId);
// Workspace-scoped: the repository root is three levels above .github/extensions/<name>/.
const repositoryRoot = fileURLToPath(new URL('../../../', import.meta.url));
const instances = new Map();

function agentView(view, awaitingAgentOnly) {
    const items = view.items
        .filter((item) => !awaitingAgentOnly || item.awaitingAgent)
        .map((item) => {
            const compact = { key: item.key, kind: item.kind, next: item.next, title: item.number ? `#${item.number} ${item.title}` : item.title };
            if (item.awaitingAgent) compact.awaitingAgent = true;
            if (item.questions.length) compact.questions = item.questions;
            if (item.detail) compact.detail = item.detail;
            if (item.blockers.length) compact.blockedBy = item.blockers.map((link) => link.number);
            if (item.blocking.length) compact.blocks = item.blocking.map((link) => link.number);
            if (item.thread.messages.length || item.thread.final || item.thread.status) compact.thread = item.thread;
            return compact;
        });
    return { ...view, items };
}

function summary(view) {
    return { revision: view.revision, items: view.items.length, awaitingAgent: view.items.filter((item) => item.awaitingAgent).length };
}

async function reportErrors(operation) {
    try {
        return await operation();
    } catch (error) {
        if (error instanceof CanvasError) {
            throw error;
        }
        throw new CanvasError(error.code || 'desk_error', error.message);
    }
}

async function deskFor(context) {
    const entry = instances.get(context.instanceId);
    if (!entry) {
        throw new CanvasError('not_open', 'Open the decision desk first.');
    }
    return (await entry.ready).desk;
}

const messageSchema = {
    type: 'object',
    additionalProperties: false,
    required: ['itemKey', 'text'],
    properties: {
        itemKey: { type: 'string', description: 'Item key from get_desk, for example "issue:3", "branch:feat/x" or "adr:0003-route-areas".' },
        text: { type: 'string', minLength: 1, maxLength: 8000 },
    },
};

await joinSession({
    canvases: [
        createCanvas({
            id: canvasId,
            displayName: 'Decision desk',
            description: 'Discuss open decisions, blockers and pending approvals for this repository, then post final answers to GitHub.',
            actions: [
                {
                    name: 'get_desk',
                    description: 'Read desk items (without issue bodies; use gh for those) and their private discussion threads. Items with awaitingAgent=true have an owner message that needs a reply.',
                    inputSchema: {
                        type: 'object',
                        additionalProperties: false,
                        properties: {
                            awaitingAgentOnly: { type: 'boolean', description: 'Return only items with an owner message awaiting a reply.' },
                        },
                    },
                    handler: (context) => reportErrors(async () => agentView(await (await deskFor(context)).view(), context.input?.awaitingAgentOnly === true)),
                },
                {
                    name: 'refresh',
                    description: 'Re-read issues, pull requests, local branches and decision records from GitHub and git.',
                    handler: (context) => reportErrors(async () => summary(await (await deskFor(context)).refresh())),
                },
                {
                    name: 'reply',
                    description: 'Add an agent reply to an item’s private discussion. This is never posted to GitHub; only the owner posts final answers.',
                    inputSchema: messageSchema,
                    handler: (context) => reportErrors(async () => summary(await (await deskFor(context)).addMessage(context.input, 'agent'))),
                },
                {
                    name: 'set_next_step',
                    description: 'Record who acts next on an item (owner, agent, research team, or settled) and a short note of where it stands: what has been answered and what remains. Any later owner note or final answer hands the item back to the agent.',
                    inputSchema: {
                        type: 'object',
                        additionalProperties: false,
                        required: ['itemKey', 'next', 'note'],
                        properties: {
                            itemKey: messageSchema.properties.itemKey,
                            next: { type: 'string', enum: nextSteps },
                            note: { type: 'string', minLength: 1, maxLength: 8000 },
                        },
                    },
                    handler: (context) => reportErrors(async () => summary(await (await deskFor(context)).setStatus(context.input, 'agent'))),
                },
            ],
            open: (context) => reportErrors(async () => {
                let entry = instances.get(context.instanceId);
                if (!entry) {
                    entry = {
                        ready: (async () => {
                            const desk = createDesk({
                                runner: createRunner(repositoryRoot),
                                createStore: (repository) => createStore(repository, dataDirectory),
                            });
                            await desk.view();
                            return { ...await startServer(desk), desk };
                        })(),
                    };
                    instances.set(context.instanceId, entry);
                }
                let running;
                try {
                    running = await entry.ready;
                    await running.desk.view();
                    return { title: 'Decision desk', url: running.url };
                } catch (error) {
                    if (instances.get(context.instanceId) === entry) {
                        instances.delete(context.instanceId);
                    }
                    await running?.close();
                    throw error;
                }
            }),
            onClose: async (context) => {
                const entry = instances.get(context.instanceId);
                if (entry) {
                    instances.delete(context.instanceId);
                    await (await entry.ready).close();
                }
            },
        }),
    ],
});
