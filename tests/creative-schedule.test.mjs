import assert from 'node:assert/strict';
import test from 'node:test';
import { initializePauseCreative, initializePausePrompt, keepEarlyPlayThroughPreroll, playCreativeSchedule } from '../resources/js/creative-schedule.js';

function pauseFixture(t, { play, mediaError = null } = {}) {
    const listeners = new Map();
    const classes = new Set();
    const resume = { addEventListener: (event, callback) => listeners.set(`resume:${event}`, callback) };
    const overlay = {
        hidden: true,
        dataset: { contentDuration: '600' },
        querySelector: (selector) => selector === '[data-pause-creative-resume]' ? resume : null,
    };
    const player = {
        el: () => ({ appendChild() {}, contains: () => false }),
        paused: () => true,
        ended: () => false,
        seeking: () => false,
        currentTime: () => 10,
        hasClass: (name) => classes.has(name),
        addClass: (name) => classes.add(name),
        removeClass: (name) => classes.delete(name),
        error: () => mediaError,
        play: play ?? (() => {
            listeners.get('play')();
            return Promise.resolve();
        }),
        on(events, callback) {
            for (const event of Array.isArray(events) ? events : [events]) {
                listeners.set(event, callback);
            }
        },
    };
    const events = [];
    const failures = [];
    globalThis.window = { clearInterval, setInterval };
    globalThis.document = { activeElement: null };
    t.after(() => {
        delete globalThis.window;
        delete globalThis.document;
    });
    const controls = initializePauseCreative(player, overlay, {
        delaySeconds: 0,
        onShow: () => events.push('shown'),
        onHide: () => events.push('hidden'),
        onResumeFailed: (message) => failures.push(message),
    });
    return { listeners, player, overlay, events, failures, classes, controls };
}

test('pause Creative emits one show/hide pair when playback resumes and stays hidden during a break', (t) => {
    const { listeners, overlay, events, classes } = pauseFixture(t);
    listeners.get('pause')();
    assert.equal(overlay.hidden, false);
    assert.equal(classes.has('creative-pause-showing'), true);
    listeners.get('play')();
    listeners.get('seeking')();
    assert.deepEqual(events, ['shown', 'hidden']);
    assert.equal(classes.has('creative-pause-showing'), false);

    listeners.get('pause')();
    listeners.get('vroll')(null, { event: 'start' });
    assert.equal(overlay.hidden, true);
    assert.deepEqual(events, ['shown', 'hidden', 'shown', 'hidden']);
});

test('the composed frame Resume button restarts playback and emits hide without a failure', async (t) => {
    const { listeners, overlay, events, failures, classes } = pauseFixture(t);
    listeners.get('pause')();

    listeners.get('resume:click')();
    await new Promise(setImmediate);

    assert.equal(overlay.hidden, true);
    assert.equal(classes.has('creative-pause-showing'), false);
    assert.deepEqual(events, ['shown', 'hidden']);
    assert.deepEqual(failures, []);
});

test('a failed resume restores controls, emits hide once, and reports the failure', async (t) => {
    const { listeners, overlay, events, failures, classes, controls } = pauseFixture(t, {
        play: () => Promise.reject(new Error('Playback blocked')),
    });
    listeners.get('pause')();

    listeners.get('resume:click')();
    await new Promise(setImmediate);
    controls.stop();
    listeners.get('dispose')();

    assert.equal(overlay.hidden, true);
    assert.equal(classes.has('creative-pause-showing'), false);
    assert.deepEqual(events, ['shown', 'hidden']);
    assert.deepEqual(failures, ['The Content could not resume. Use the player controls to try again.']);
});

test('an interrupted resume does not falsely close the frame or report a failure', async (t) => {
    const { listeners, overlay, events, failures } = pauseFixture(t, {
        play: () => Promise.reject(Object.assign(new Error('Interrupted'), { name: 'AbortError' })),
    });
    listeners.get('pause')();

    listeners.get('resume:click')();
    await new Promise(setImmediate);

    assert.equal(overlay.hidden, false);
    assert.deepEqual(events, ['shown']);
    assert.deepEqual(failures, []);
});

test('a media error restores controls and emits hide without duplicating the player error notification', async (t) => {
    const { listeners, overlay, events, failures, classes } = pauseFixture(t, {
        play: () => Promise.reject(new Error('Media failed')),
        mediaError: { code: 3 },
    });
    listeners.get('pause')();

    listeners.get('resume:click')();
    await new Promise(setImmediate);

    assert.equal(overlay.hidden, true);
    assert.equal(classes.has('creative-pause-showing'), false);
    assert.deepEqual(events, ['shown', 'hidden']);
    assert.deepEqual(failures, []);
});

test('terminal stop ignores a queued pause and prevents the frame Resume button from restarting playback', (t) => {
    let plays = 0;
    const { listeners, overlay, events, controls } = pauseFixture(t, { play: () => { plays++; } });
    listeners.get('pause')();

    controls.stop();
    listeners.get('pause')();
    listeners.get('seeked')();
    listeners.get('resume:click')();

    assert.equal(overlay.hidden, true);
    assert.equal(plays, 0);
    assert.deepEqual(events, ['shown', 'hidden']);
});

test('terminal stop prevents queued player events from reopening the pause prompt', (t) => {
    const { listeners, player } = pauseFixture(t);
    player.paused = () => false;
    const prompt = { hidden: true };
    const events = [];
    const controls = initializePausePrompt(player, prompt, {
        atSeconds: 1,
        isSatisfied: () => false,
        onShow: () => events.push('shown'),
    });
    controls.update();
    assert.equal(prompt.hidden, false);

    controls.stop();
    listeners.get('timeupdate')();

    assert.equal(prompt.hidden, true);
    assert.deepEqual(events, ['shown']);
});

function prerollSwapFixture({ play = () => Promise.resolve() } = {}) {
    const listeners = new Map();
    const player = {
        source: 'content.m3u8',
        plays: 0,
        pauses: 0,
        currentSrc() {
            return this.source;
        },
        play() {
            this.plays++;
            return play();
        },
        pause() {
            this.pauses++;
        },
        error() {
            return null;
        },
        on: (event, callback) => listeners.set(event, callback),
        off: (event, callback) => listeners.get(event) === callback && listeners.delete(event),
    };
    const emit = (event) => listeners.get(event)?.();

    return { player, emit };
}

test('Play pressed before vroll swaps in the preroll starts the preroll Creative once it loads', () => {
    const { player, emit } = prerollSwapFixture();
    keepEarlyPlayThroughPreroll(player, 'preroll.m3u8');

    emit('play');
    emit('loadstart');
    assert.equal(player.plays, 0, 'a Content load is not the preroll swap');

    player.source = 'preroll.m3u8';
    emit('pause');
    emit('loadstart');
    assert.equal(player.plays, 1);

    emit('loadstart');
    assert.equal(player.plays, 1, 'the guard ends after the preroll swap');
});

test('the preroll swap does not start playback the viewer has not asked for', () => {
    const { player, emit } = prerollSwapFixture();
    keepEarlyPlayThroughPreroll(player, 'preroll.m3u8');

    player.source = 'preroll.m3u8';
    emit('loadstart');
    emit('play');
    emit('loadstart');

    assert.equal(player.plays, 0);
});

test('Pause before the preroll swap cancels the pending start', async () => {
    const { player, emit } = prerollSwapFixture();
    keepEarlyPlayThroughPreroll(player, 'preroll.m3u8');
    emit('play');
    emit('pause');

    player.source = 'preroll.m3u8';
    emit('loadstart');
    await Promise.resolve();

    assert.equal(player.plays, 0);
    assert.equal(player.pauses, 1, 'also cancels a start queued by vroll on mobile');
});

test('an interrupted preroll restart does not show a retry message', async () => {
    const { player, emit } = prerollSwapFixture({ play: () => Promise.reject(new DOMException('', 'AbortError')) });
    const failures = [];
    keepEarlyPlayThroughPreroll(player, 'preroll.m3u8', (message) => failures.push(message));
    emit('play');

    player.source = 'preroll.m3u8';
    emit('loadstart');
    await Promise.resolve();

    assert.deepEqual(failures, []);
});

test('a subsecond opening break shows a retry message if replay is blocked and clears it on playback', async (t) => {
    class Status {}
    globalThis.HTMLElement = Status;
    globalThis.window = { videojs: { addLanguage() {} } };
    t.after(() => {
        delete globalThis.HTMLElement;
        delete globalThis.window;
    });
    const status = Object.assign(new Status(), { hidden: true, textContent: '' });
    const breaks = [
        { position: 1, at_seconds: 45, creatives: [{ sources: [{ src: 'later.m3u8' }] }] },
        { position: 2, at_seconds: 0.5, creatives: [{ sources: [{ src: 'opening.m3u8' }] }] },
    ];
    const elements = {
        '[data-creative-schedule]': { textContent: JSON.stringify({ breaks }) },
        '[data-player-error]': status,
    };
    const { player, emit } = prerollSwapFixture({ play: () => Promise.reject(new DOMException('', 'NotAllowedError')) });
    player.vroll = () => {};
    player.language = () => 'en';
    player.one = (event, callback) => {
        const once = () => {
            player.off(event, once);
            callback();
        };
        player.on(event, once);
    };
    playCreativeSchedule({ querySelector: (selector) => elements[selector] }, player, {});
    emit('play');

    player.source = 'opening.m3u8';
    emit('loadstart');
    await Promise.resolve();

    assert.equal(status.hidden, false);
    assert.match(status.textContent, /Press Play to try again/);

    emit('playing');
    assert.equal(status.hidden, true);
    assert.equal(status.textContent, '');
});
