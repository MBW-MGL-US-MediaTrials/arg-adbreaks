import assert from 'node:assert/strict';
import test from 'node:test';
import { createPlaybackClock } from '../resources/js/playback-clock.js';

const state = (position, contentPlaying = true, pauseVisible = false, playbackRate = 1, contentStopped = false) =>
    ({ position, contentPlaying, pauseVisible, playbackRate, contentStopped });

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
    clock.sample(0, state(0, true, false, 2));
    assert.equal(clock.sample(2500, state(5, true, false, 2)).content_ms, 2500);
});

test('slow playback earns wall time, including a rate change and the final ended interval', () => {
    const clock = createPlaybackClock(0);
    clock.sample(0, state(0, true, false, 0.5));
    assert.equal(clock.sample(2500, state(1.25, true, false, 2)).content_ms, 2500);
    assert.equal(clock.sample(4750, state(5.75, true, false, 2)).content_ms, 4750);
    assert.equal(clock.sample(5000, state(6.25, false, false, 2, true)).content_ms, 5000);
});

test('pause and waiting credit only real movement, while seek and Creative transitions do not', () => {
    const clock = createPlaybackClock(0);
    clock.sample(0, state(0, true, false, 0.5));
    assert.equal(clock.sample(250, state(0.125, false, false, 0.5, true)).content_ms, 250);
    clock.sample(1000, state(0.125, true, false, 0.5));
    assert.equal(clock.sample(1250, state(0.125, false, false, 0.5, true)).content_ms, 250);
    clock.sample(1500, state(0.125, true, false, 0.5));
    assert.equal(clock.sample(1750, state(90, false, false, 0.5)).content_ms, 250);
    clock.sample(2000, state(90, true, false, 0.5));
    assert.equal(clock.sample(2250, state(0, false, false, 0.5)).content_ms, 250);
});

test('fractional millisecond progress accumulates instead of being lost at each sample', () => {
    const clock = createPlaybackClock(0);
    clock.sample(0, state(0, true, false, 0.5));
    for (let time = 1; time <= 1000; time++) {
        clock.sample(time, state(time / 2000, true, false, 0.5));
    }
    assert.equal(clock.sample(1000, state(0.5, false, false, 0.5, true)).content_ms, 1000);
});
