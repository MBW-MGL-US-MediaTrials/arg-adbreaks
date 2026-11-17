import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeRespondentPlayback } from '../resources/js/respondent-playback.js';

test('respondent playback samples speed changes once without sending an unsupported event', async (t) => {
    let now = 0;
    let position = 0;
    let rate = 0.5;
    let paused = false;
    const listeners = new Map();
    const timers = [];
    const original = new Map();
    const replace = (name, value) => {
        original.set(name, Object.getOwnPropertyDescriptor(globalThis, name));
        Object.defineProperty(globalThis, name, { configurable: true, writable: true, value });
    };
    const observer = class {
        observe() {}
        disconnect() {}
    };
    replace('performance', { now: () => now });
    replace('window', {
        videojs: { addLanguage() {} },
        setInterval: (callback) => { timers.push(callback); return timers.length; },
        clearInterval() {},
        addEventListener() {},
        innerWidth: 1200,
        innerHeight: 800,
    });
    replace('document', {
        hidden: false,
        fullscreenElement: null,
        hasFocus: () => true,
        addEventListener() {},
        querySelector: () => ({ content: 'test-token' }),
    });
    replace('IntersectionObserver', observer);
    replace('ResizeObserver', observer);
    replace('HTMLElement', class {});
    t.after(() => {
        for (const [name, descriptor] of original) {
            if (descriptor) {
                Object.defineProperty(globalThis, name, descriptor);
            } else {
                delete globalThis[name];
            }
        }
    });

    const element = { getBoundingClientRect: () => ({ width: 800, height: 450 }) };
    const player = {
        on(names, callback) {
            for (const name of Array.isArray(names) ? names : [names]) {
                if (!listeners.has(name)) listeners.set(name, []);
                listeners.get(name).push(callback);
            }
        },
        currentTime: () => position,
        playbackRate: () => rate,
        paused: () => paused,
        seeking: () => false,
        ended: () => false,
        hasClass: () => false,
        el: () => element,
        isFullscreen: () => false,
        language: () => 'en',
        vroll() {},
    };
    const button = { hidden: true, addEventListener() {} };
    const root = {
        dataset: { watchedMs: '0', continueAfterMs: '5000', pageId: 'page', eventsUrl: '/events' },
        querySelector(selector) {
            return {
                '[data-save-status]': { hidden: true },
                '[data-retry-save]': { hidden: true, addEventListener() {} },
                '[data-continue]': button,
                '[data-creative-schedule]': { textContent: '{"breaks":[],"pause_creative":null}' },
            }[selector] ?? null;
        },
    };
    const requests = [];
    t.mock.method(globalThis, 'fetch', async (_url, options) => {
        requests.push(JSON.parse(options.body));
        return { ok: true, json: async () => ({ last_sequence: requests.at(-1).events.at(-1).sequence }) };
    });
    const emit = (event) => listeners.get(event).forEach((callback) => callback());

    initializeRespondentPlayback(root, player);
    emit('play');
    emit('playing');
    now = 2000;
    position = 1;
    rate = 2;
    emit('ratechange');
    now = 4250;
    position = 5.5;
    paused = true;
    emit('pause');
    timers[1]();
    await new Promise(setImmediate);

    assert.equal(listeners.get('ratechange').length, 1);
    const events = requests[0].events;
    assert.equal(events.at(-1).content_ms, 4250);
    assert.ok(events.every((event) => event.event !== 'ratechange'));
});
