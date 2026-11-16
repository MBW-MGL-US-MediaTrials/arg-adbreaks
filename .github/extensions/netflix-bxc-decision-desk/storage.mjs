import { createHash, randomUUID } from 'node:crypto';
import { mkdir, open, readFile, rename, unlink, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

const format = 'netflix-bxc-decision-desk';
const version = 1;
const maxText = 8000;
const keyPattern = /^(?:(?:issue|pr):\d{1,7}|branch:[\w./-]{1,200}|adr:[\w-]{1,200})$/;

export function fail(code, message) {
    throw Object.assign(new Error(message), { code });
}

function isObject(value) {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function hasKeys(value, keys) {
    return isObject(value) && Object.keys(value).length === keys.length && keys.every((key) => Object.hasOwn(value, key));
}

function validText(value) {
    return typeof value === 'string' && value.trim() !== '' && value.length <= maxText;
}

function validMessage(message) {
    return hasKeys(message, ['id', 'role', 'text', 'at'])
        && typeof message.id === 'string' && ['owner', 'agent'].includes(message.role)
        && validText(message.text) && typeof message.at === 'string';
}

function validFinal(final) {
    return final === null || (hasKeys(final, ['text', 'at', 'url'])
        && validText(final.text) && typeof final.at === 'string' && (final.url === null || typeof final.url === 'string'));
}

export const nextSteps = ['owner', 'agent', 'research', 'settled'];

function validStatus(status) {
    return status === undefined || (hasKeys(status, ['next', 'note', 'by', 'at'])
        && nextSteps.includes(status.next) && (status.note === null || validText(status.note))
        && ['owner', 'agent'].includes(status.by) && typeof status.at === 'string');
}

// Threads saved before `earlier` or `status` existed load without them.
function validThread(thread) {
    const keys = ['messages', 'final', ...['earlier', 'status'].filter((key) => Object.hasOwn(thread ?? {}, key))];
    return hasKeys(thread, keys) && Array.isArray(thread.messages)
        && thread.messages.every(validMessage) && validFinal(thread.final)
        && (thread.earlier === undefined || (Array.isArray(thread.earlier) && thread.earlier.every((final) => final !== null && validFinal(final))))
        && validStatus(thread.status);
}

export function validateMessageInput(input) {
    if (!hasKeys(input, ['itemKey', 'text']) || typeof input.itemKey !== 'string' || !keyPattern.test(input.itemKey) || !validText(input.text)) {
        fail('invalid_input', `Provide a known item key and text of 1–${maxText} characters.`);
    }
}

export function createStore(repository, dataDirectory) {
    const path = join(dataDirectory, `${createHash('sha256').update(repository).digest('hex')}.json`);
    const lockPath = `${path}.lock`;

    function initialState() {
        return { format, version, repository, revision: 0, threads: {} };
    }

    async function readState() {
        await mkdir(dataDirectory, { recursive: true, mode: 0o700 });
        let contents;
        try {
            contents = await readFile(path, 'utf8');
        } catch (error) {
            if (error.code === 'ENOENT') {
                return initialState();
            }
            throw error;
        }
        let state;
        try {
            state = JSON.parse(contents);
        } catch {
            fail('storage_corrupt', `Saved discussion at ${path} is not valid JSON. It has not been overwritten.`);
        }
        if (!hasKeys(state, ['format', 'version', 'repository', 'revision', 'threads']) || state.format !== format
            || state.version !== version || !Number.isSafeInteger(state.revision) || state.revision < 0
            || !isObject(state.threads) || Object.entries(state.threads).some(([key, thread]) => !keyPattern.test(key) || !validThread(thread))) {
            fail('storage_corrupt', `Saved discussion at ${path} is corrupt or uses an unsupported format. It has not been overwritten.`);
        }
        if (state.repository !== repository) {
            fail('identity_conflict', 'The saved discussion belongs to a different repository.');
        }
        for (const thread of Object.values(state.threads)) {
            thread.earlier ??= [];
        }
        return state;
    }

    async function writeState(state) {
        const temporary = `${path}.${randomUUID()}.tmp`;
        try {
            await writeFile(temporary, `${JSON.stringify(state, null, 2)}\n`, { flag: 'wx', mode: 0o600 });
            await rename(temporary, path);
        } catch (error) {
            await unlink(temporary).catch(() => {});
            throw error;
        }
    }

    async function locked(change) {
        await mkdir(dataDirectory, { recursive: true, mode: 0o700 });
        let lock;
        try {
            lock = await open(lockPath, 'wx', 0o600);
        } catch (error) {
            if (error.code === 'EEXIST') {
                fail('storage_busy', `Another view is saving, or a stale lock remains at ${lockPath}. Retry shortly.`);
            }
            throw error;
        }
        try {
            const state = await readState();
            const result = await change(state);
            state.revision += 1;
            await writeState(state);
            return result ?? state;
        } finally {
            await lock.close();
            await unlink(lockPath);
        }
    }

    const threadFor = (state, key) => (state.threads[key] ??= { messages: [], final: null, earlier: [] });

    return {
        path,
        read: readState,
        // A status without a note keeps the existing note, so changing who acts next never discards the context.
        async setStatus(input, by) {
            if (!isObject(input) || Object.keys(input).some((key) => !['itemKey', 'next', 'note'].includes(key))
                || typeof input.itemKey !== 'string' || !keyPattern.test(input.itemKey) || !nextSteps.includes(input.next)
                || (input.note !== undefined && input.note !== null && !validText(input.note))) {
                fail('invalid_input', `Provide a known item key, a next step (${nextSteps.join(', ')}) and an optional note of 1–${maxText} characters.`);
            }
            return locked((state) => {
                const thread = threadFor(state, input.itemKey);
                const note = typeof input.note === 'string' ? input.note.trim() : (thread.status?.note ?? null);
                thread.status = { next: input.next, note, by, at: new Date().toISOString() };
            });
        },
        async addMessage(input, role) {
            validateMessageInput(input);
            return locked((state) => {
                threadFor(state, input.itemKey).messages.push({ id: randomUUID(), role, text: input.text.trim(), at: new Date().toISOString() });
            });
        },
        // Runs the GitHub post inside the lock, and checks every answer ever recorded on the item, so the same text is never posted twice.
        async recordFinal(input, post) {
            validateMessageInput(input);
            let url;
            try {
                return await locked(async (state) => {
                    const thread = threadFor(state, input.itemKey);
                    const text = input.text.trim();
                    const previous = [thread.final, ...thread.earlier].find((final) => final?.text === text);
                    if (previous) {
                        fail('already_posted', `This answer was already recorded${previous.url ? `: ${previous.url}` : '.'}`);
                    }
                    url = await post(text);
                    if (thread.final) {
                        thread.earlier.push(thread.final);
                    }
                    thread.final = { text, at: new Date().toISOString(), url };
                });
            } catch (error) {
                if (url && error.code !== 'already_posted') {
                    error.message = `The answer was posted to ${url}, but saving it locally failed: ${error.message}`;
                }
                throw error;
            }
        },
    };
}
