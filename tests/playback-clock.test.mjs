import assert from 'node:assert/strict';
import test from 'node:test';
import { createPlaybackClock } from '../resources/js/playback-clock.js';

const state = (position, contentPlaying = true, pauseVisible = false) => ({ position, contentPlaying, pauseVisible });

test('Continue requires five seconds of actual playback, not a forward seek or stall', () => {
    const clock = createPlaybackClock(0);
    clock.sample(0, state(0));
    assert.equal(clock.sample(2000, state(2)).content_ms, 2000);
    clock.sample(2000, state(2, false));
    clock.sample(2100, state(90, false));
    clock.sample(2200, state(90));
    assert.equal(clock.sample(4200, state(92)).content_ms, 4000);
    assert.equal(clock.sample(9000, state(92)).content_ms, 4000);
    assert.equal(clock.sample(9999, state(92.999)).content_ms, 4999);
    assert.equal(clock.sample(10001, state(93.001)).content_ms, 5001);
});

test('Creative time and paused time do not count towards Continue', () => {
    const clock = createPlaybackClock(0);
    clock.sample(0, state(0, false));
    clock.sample(20000, state(20, false));
    clock.sample(20000, state(1));
    assert.equal(clock.sample(21000, state(2)).content_ms, 1000);
    clock.sample(21000, state(2, false));
    assert.equal(clock.sample(31000, state(2, false)).content_ms, 1000);
});

test('pause exposure excludes hidden intervals and accumulates across appearances', () => {
    const clock = createPlaybackClock(0);
    clock.sample(0, state(0, false));
    clock.sample(1000, state(0, false, true));
    assert.equal(clock.sample(3500, state(0, false, false)).pause_visible_ms, 2500);
    assert.equal(clock.sample(20000, state(0, false, true)).pause_visible_ms, 2500);
    assert.equal(clock.sample(21500, state(0, false, false)).pause_visible_ms, 4000);
    assert.equal(clock.sample(30000, state(0, false)).pause_visible_ms, 4000);
});

test('faster playback earns wall time rather than media timeline distance', () => {
    const clock = createPlaybackClock(0);
    clock.sample(0, state(0));
    assert.equal(clock.sample(2500, state(5)).content_ms, 2500);
});
