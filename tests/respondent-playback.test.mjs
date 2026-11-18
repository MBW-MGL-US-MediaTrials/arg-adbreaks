import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeRespondentPlayback } from '../resources/js/respondent-playback.js';

function setUpPlayback(t, dataset = {}) {
    const state = { now: 0, position: 0, rate: 1, paused: false };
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
    replace('performance', { now: () => state.now });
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
        currentTime: () => state.position,
        playbackRate: () => state.rate,
        paused: () => state.paused,
        pause() { state.paused = true; },
        controls() {},
        seeking: () => false,
        ended: () => false,
        hasClass: () => false,
        el: () => element,
        isFullscreen: () => false,
        language: () => 'en',
        vroll() {},
    };
    const clicks = [];
    const button = { hidden: true, disabled: false, textContent: 'Continue', addEventListener: (_name, callback) => clicks.push(callback) };
    const returnForm = { submitted: 0, submit() { this.submitted++; } };
    const root = {
        dataset: { watchedMs: '0', continueAfterMs: '5000', pageId: 'page', eventsUrl: '/events', ...dataset },
        querySelector(selector) {
            return {
                '[data-save-status]': { hidden: true },
                '[data-retry-save]': { hidden: true, addEventListener() {} },
                '[data-continue]': button,
                '[data-survey-return]': returnForm,
                '[data-creative-schedule]': { textContent: '{"breaks":[],"pause_creative":null}' },
            }[selector] ?? null;
        },
    };
    const requests = [];
    t.mock.method(globalThis, 'fetch', async (_url, options) => {
        const body = JSON.parse(options.body);
        requests.push(body);
        return { ok: true, json: async () => ({ last_sequence: body.events.at(-1).sequence, completed: body.complete }) };
    });
    const emit = (event) => listeners.get(event).forEach((callback) => callback());

    initializeRespondentPlayback(root, player);

    return { state, listeners, timers, button, returnForm, requests, emit };
}

test('respondent playback samples speed changes once without sending an unsupported event', async (t) => {
    const { state, listeners, timers, requests, emit } = setUpPlayback(t);
    state.rate = 0.5;
    emit('play');
    emit('playing');
    state.now = 2000;
    state.position = 1;
    state.rate = 2;
    emit('ratechange');
    state.now = 4250;
    state.position = 5.5;
    state.paused = true;
    emit('pause');
    timers[1]();
    await new Promise(setImmediate);

    assert.equal(listeners.get('ratechange').length, 1);
    const events = requests[0].events;
    assert.equal(events.at(-1).content_ms, 4250);
    assert.ok(events.every((event) => event.event !== 'ratechange'));
});

test('with automatic return, reaching the trigger saves the finish and returns to the survey once without a click', async (t) => {
    const { state, timers, button, returnForm, requests, emit } = setUpPlayback(t, { autoRedirect: 'true' });
    emit('play');
    emit('playing');
    state.now = 4900;
    state.position = 4.9;
    timers[0]();
    await new Promise(setImmediate);
    assert.equal(returnForm.submitted, 0);

    state.now = 5000;
    state.position = 5;
    timers[0]();
    timers[0]();
    await new Promise(setImmediate);

    assert.equal(returnForm.submitted, 1);
    assert.equal(button.hidden, true);
    assert.equal(requests.filter((request) => request.complete).length, 1);
    assert.equal(requests.at(-1).events.at(-1).event, 'continue');
});

test('without automatic return, reaching the trigger only shows Continue', async (t) => {
    const { state, timers, button, returnForm, requests, emit } = setUpPlayback(t);
    emit('play');
    emit('playing');
    state.now = 5000;
    state.position = 5;
    timers[0]();
    await new Promise(setImmediate);

    assert.equal(button.hidden, false);
    assert.equal(returnForm.submitted, 0);
    assert.ok(requests.every((request) => !request.complete));
});
