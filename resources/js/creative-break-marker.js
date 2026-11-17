const SHORTCUT_IGNORED_TARGETS = 'input, select, textarea, button, a, [contenteditable], .video-js';

export function formatTimecode(seconds) {
    const milliseconds = Math.max(0, Math.round(seconds * 1000));
    const totalSeconds = Math.floor(milliseconds / 1000);
    const hours = Math.floor(totalSeconds / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const fraction = `${String(totalSeconds % 60).padStart(2, '0')}.${String(milliseconds % 1000).padStart(3, '0')}`;

    return hours > 0 ? `${hours}:${String(minutes).padStart(2, '0')}:${fraction}` : `${minutes}:${fraction}`;
}

/**
 * Returns the time at the middle of the frame `frames` away from the one shown at `seconds`.
 * Seeking to a frame's middle avoids landing on a boundary that browsers may resolve to either neighbour.
 */
export function frameStepTarget(seconds, frames, frameRate) {
    const currentFrame = Math.floor(seconds * frameRate + 1e-6);

    return (Math.max(0, currentFrame + frames) + 0.5) / frameRate;
}

/**
 * Adds the break-marking controls around an initialized player: time readout, nudges, frame steps, mark, jump and timeline ticks.
 */
export function initializeCreativeBreakMarker(root, player) {
    const readout = root.querySelector('[data-current-time]');
    const markForm = root.querySelector('[data-mark-form]');
    const controls = root.querySelectorAll('[data-seek-by], [data-step-frames], [data-jump-to], [data-mark-form] button');
    const frameRate = Number.parseFloat(root.dataset.frameRate ?? '');
    const canStepFrames = Number.isFinite(frameRate) && frameRate > 0;
    const breakSeconds = [...root.querySelectorAll('[data-break-seconds]')].map((creativeBreak) => Number(creativeBreak.dataset.breakSeconds));

    const seekTo = (seconds) => {
        const duration = player.duration();
        const upperBound = Number.isFinite(duration) ? duration : seconds;
        player.currentTime(Math.min(Math.max(0, seconds), upperBound));
    };

    const stepFrames = (frames) => {
        if (!canStepFrames) {
            return;
        }

        player.pause();
        seekTo(frameStepTarget(player.currentTime(), frames, frameRate));
    };

    const showTime = () => {
        if (readout) {
            readout.textContent = formatTimecode(player.currentTime());
        }
    };

    const drawTicks = () => {
        const duration = player.duration();
        const progress = player.el().querySelector('.vjs-progress-holder');

        if (!progress || !Number.isFinite(duration) || duration <= 0) {
            return;
        }

        progress.querySelectorAll('[data-break-tick]').forEach((tick) => tick.remove());
        breakSeconds.forEach((seconds) => {
            const tick = document.createElement('div');
            tick.dataset.breakTick = '';
            tick.className = 'creative-break-tick';
            tick.style.left = `${(seconds / duration) * 100}%`;
            progress.append(tick);
        });
    };

    const mark = () => {
        if (!markForm) {
            return;
        }

        player.pause();
        markForm.elements.time.value = player.currentTime().toFixed(3);
        markForm.submit();
    };

    /**
     * Video.js can defer a seek issued while the source is settling and later replay a stale start time,
     * so hold the start position briefly after load and release it as soon as the engineer takes over.
     */
    const holdStartPosition = (startAt) => {
        let timer;
        const reapply = () => {
            if (Math.abs(player.currentTime() - startAt) >= 0.05) {
                seekTo(startAt);
            }
        };
        const release = () => {
            window.clearInterval(timer);
            player.off(['canplay', 'seeked'], reapply);
            root.removeEventListener('pointerdown', release);
            document.removeEventListener('keydown', release);
            showTime();
        };

        root.addEventListener('pointerdown', release);
        document.addEventListener('keydown', release);
        player.on(['canplay', 'seeked'], reapply);
        timer = window.setInterval(reapply, 250);
        window.setTimeout(release, 5000);
        reapply();
    };

    player.on(['timeupdate', 'seeked', 'seeking'], showTime);
    player.on(['loadedmetadata', 'durationchange'], drawTicks);
    player.one('loadedmetadata', () => {
        controls.forEach((control) => {
            control.disabled = false;
        });

        const startAt = Number.parseFloat(root.dataset.startAt ?? '');

        if (Number.isFinite(startAt) && startAt > 0) {
            holdStartPosition(startAt);
        }

        showTime();
    });

    root.querySelectorAll('[data-seek-by]').forEach((button) => {
        button.addEventListener('click', () => seekTo(player.currentTime() + Number(button.dataset.seekBy)));
    });

    root.querySelectorAll('[data-step-frames]').forEach((button) => {
        button.addEventListener('click', () => stepFrames(Number(button.dataset.stepFrames)));
    });

    root.querySelectorAll('[data-jump-to]').forEach((button) => {
        button.addEventListener('click', () => {
            player.pause();
            seekTo(Number(button.dataset.jumpTo));
        });
    });

    markForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        mark();
    });

    document.addEventListener('keydown', (event) => {
        if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.altKey || player.readyState() < 1) {
            return;
        }

        if (event.target instanceof Element && event.target.closest(SHORTCUT_IGNORED_TARGETS)) {
            return;
        }

        if (event.key === 'm' || event.key === 'M') {
            event.preventDefault();
            mark();
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            const step = event.shiftKey ? 5 : 1;
            seekTo(player.currentTime() + (event.key === 'ArrowLeft' ? -step : step));
        } else if (canStepFrames && (event.key === ',' || event.key === '.')) {
            event.preventDefault();
            stepFrames(event.key === ',' ? -1 : 1);
        }
    });
}
