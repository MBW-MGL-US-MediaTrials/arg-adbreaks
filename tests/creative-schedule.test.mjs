import assert from 'node:assert/strict';
import test from 'node:test';
import { initializePauseCreative } from '../resources/js/creative-schedule.js';

test('pause Creative emits one show/hide pair when playback resumes and stays hidden during a pod', () => {
    const listeners = new Map();
    const player = {
        el: () => ({ appendChild() {} }),
        paused: () => true,
        ended: () => false,
        seeking: () => false,
        hasClass: () => false,
        on(events, callback) {
            for (const event of Array.isArray(events) ? events : [events]) {
                listeners.set(event, callback);
            }
        },
    };
    const overlay = { hidden: true };
    const events = [];
    globalThis.window = { clearInterval, setInterval };
    try {
        initializePauseCreative(player, overlay, {
            delaySeconds: 0,
            onShow: () => events.push('shown'),
            onHide: () => events.push('hidden'),
        });
        listeners.get('pause')();
        assert.equal(overlay.hidden, false);
        listeners.get('play')();
        listeners.get('seeking')();
        assert.deepEqual(events, ['shown', 'hidden']);

        listeners.get('pause')();
        listeners.get('vroll')(null, { event: 'start' });
        assert.equal(overlay.hidden, true);
        assert.deepEqual(events, ['shown', 'hidden', 'shown', 'hidden']);
    } finally {
        delete globalThis.window;
    }
});
