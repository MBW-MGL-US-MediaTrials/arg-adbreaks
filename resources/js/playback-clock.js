/**
 * Counts wall-clock Content playback without credit for seeking, stalls or Creative playback.
 * Exposure uses the preceding visibility state so a hide event closes the visible interval.
 */
export function createPlaybackClock(startedAt) {
    let previous = null;
    let contentMs = 0;
    let pauseVisibleMs = 0;

    return {
        sample(now, state) {
            now = Math.floor(now - startedAt);
            if (previous) {
                const elapsed = Math.max(0, now - previous.now);
                if (previous.state.pauseVisible) {
                    pauseVisibleMs += Math.floor(elapsed);
                } else if (previous.state.contentPlaying && (state.contentPlaying || state.contentStopped)) {
                    const mediaDelta = Math.max(0, (state.position - previous.state.position) * 1000);
                    contentMs += Math.min(elapsed, mediaDelta / previous.state.playbackRate);
                }
            }

            previous = { now, state };

            return {
                elapsed_ms: now,
                content_ms: Math.floor(contentMs + 1e-6),
                pause_visible_ms: pauseVisibleMs,
            };
        },
    };
}

export function updateContinue(root, watchedMs) {
    const remaining = Math.max(0, Number(root.dataset.continueAfterMs) - watchedMs);
    const output = root.querySelector('[data-continue-countdown]');
    const button = root.querySelector('[data-continue]');

    if (output) {
        output.textContent = remaining > 0
            ? `Continue available after ${(remaining / 1000).toFixed(1)} s more Content playback.`
            : 'Continue is available.';
    }

    if (button) {
        button.hidden = remaining > 0;
    }
}
