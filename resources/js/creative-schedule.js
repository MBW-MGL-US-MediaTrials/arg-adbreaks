const TICK_MS = 100;

/**
 * Nuevo's vroll plugin marks the player with this class while it plays a Creative. The name is Nuevo's; keep it behind this helper.
 */
export function isCreativePlaying(player) {
    return player.hasClass('vjs-ad-playing');
}

/**
 * Builds the vroll list: Creatives that share a break time play back to back, in lineup order.
 */
export function vrollCreatives(breaks, { skipAfterSeconds = null } = {}) {
    return breaks.flatMap((creativeBreak) =>
        creativeBreak.creatives.map((creative, index) => ({
            id: `break-${creativeBreak.position}-creative-${index + 1}`,
            src: creative.sources[0].src,
            type: creative.sources[0].type,
            offset: creativeBreak.at_seconds,
            ...(skipAfterSeconds === null ? {} : { skip: skipAfterSeconds }),
        })),
    );
}

/**
 * Nuevo's vroll swaps the preroll Creative in with `player.src()` once the Content first loads. That aborts playback the
 * viewer already started, and on desktop vroll waits for a second Play. Carry the last Content play/pause intent
 * across that swap, ignoring events that belong to the incoming source.
 */
export function keepEarlyPlayThroughPreroll(player, prerollSrc, onPlayFailed = console.error) {
    let intent = null;
    let stopped = false;
    const onPlay = () => {
        if (player.currentSrc() !== prerollSrc) {
            intent = 'play';
        }
    };
    const onPause = () => {
        if (intent === 'play' && player.currentSrc() !== prerollSrc) {
            intent = 'pause';
        }
    };
    const onLoadStart = () => {
        if (player.currentSrc() !== prerollSrc) {
            return;
        }

        detach();

        if (intent === 'play') {
            Promise.resolve(player.play()).catch((error) => {
                if (!stopped && error?.name !== 'AbortError' && !player.error()) {
                    onPlayFailed('The opening Creative could not start. Press Play to try again.');
                }
            });
        } else if (intent === 'pause') {
            // Let any vroll play queued for this loadstart (on mobile) reach the tech before cancelling it.
            queueMicrotask(() => {
                if (!stopped && player.currentSrc() === prerollSrc) {
                    player.pause();
                }
            });
        }
    };
    const detach = () => {
        player.off('play', onPlay);
        player.off('pause', onPause);
        player.off('loadstart', onLoadStart);
    };

    player.on('play', onPlay);
    player.on('pause', onPause);
    player.on('loadstart', onLoadStart);

    return {
        stop() {
            stopped = true;
            detach();
        },
    };
}

/**
 * The pause Creative's time-left line: whole minutes of Content left, rounded up, so it reaches 0 only at the end. Creative breaks are not counted.
 */
export function describeTimeLeft(contentSecondsLeft) {
    const minutes = Math.max(0, Math.ceil(contentSecondsLeft / 60));

    return minutes === 1 ? '1 minute left' : `${minutes} minutes left`;
}

/**
 * Fills the composed frame's time left and progress bar from the Content position. Both use the Content duration from the catalog,
 * falling back to the player's, so a Creative's source never stands in for the Content.
 */
function updatePauseCreativeFrame(player, overlay) {
    const duration = Number(overlay.dataset.contentDuration) || player.duration();
    const timeLeft = overlay.querySelector('[data-pause-creative-time-left]');
    const progress = overlay.querySelector('[data-pause-creative-progress]');

    if (!Number.isFinite(duration) || duration <= 0) {
        timeLeft?.replaceChildren();
        progress?.style.setProperty('width', '0%');

        return;
    }

    const position = Math.min(Math.max(player.currentTime(), 0), duration);

    if (timeLeft) {
        timeLeft.textContent = describeTimeLeft(duration - position);
    }

    progress?.style.setProperty('width', `${(position / duration) * 100}%`);
}

/**
 * Shows the pause Creative once the Content has stayed paused for `delaySeconds`, and hides it as soon as playback resumes or seeks.
 * `onCountdown` receives the seconds remaining, 0 when the image is showing, or null when no countdown is running.
 * `onHide` fires once when a visible frame closes, including after a failed resume.
 * While it shows, the player's own controls are hidden and the frame's play button resumes the Content.
 * If resuming fails, the frame closes so the player's controls are back, and `onResumeFailed` receives a message to show.
 */
export function initializePauseCreative(player, overlay, { delaySeconds, onCountdown = () => {}, onShow = () => {}, onHide = () => {}, onResumeFailed = console.error }) {
    player.el().appendChild(overlay);

    let timer = null;
    let stopped = false;
    const resume = overlay.querySelector('[data-pause-creative-resume]');

    resume?.addEventListener('click', () => {
        if (stopped) {
            return;
        }
        Promise.resolve(player.play()).catch((error) => {
            // A later pause interrupts play() on purpose; that is not a failure.
            if (stopped || error?.name === 'AbortError') {
                return;
            }

            hide();

            // Video.js reports media errors through its own error event.
            if (!player.error()) {
                onResumeFailed('The Content could not resume. Use the player controls to try again.');
            }
        });
    });

    const hide = () => {
        window.clearInterval(timer);
        timer = null;
        const wasShowing = !overlay.hidden;
        overlay.hidden = true;
        player.removeClass('creative-pause-showing');
        if (wasShowing) {
            onHide();
        }
        onCountdown(null);
    };

    const show = () => {
        const hadFocus = player.el().contains(document.activeElement);

        updatePauseCreativeFrame(player, overlay);
        overlay.hidden = false;
        player.addClass('creative-pause-showing');

        // The hidden control bar may have held focus; keep keyboard users on a way back to the Content.
        if (hadFocus) {
            resume?.focus({ preventScroll: true });
        }

        onShow();
    };

    const start = () => {
        if (stopped) {
            return;
        }
        hide();

        if (!player.paused() || player.ended() || player.seeking() || isCreativePlaying(player)) {
            return;
        }

        const startedAt = performance.now();
        const tick = () => {
            if (stopped) {
                return;
            }
            const remaining = Math.max(0, delaySeconds - (performance.now() - startedAt) / 1000);
            onCountdown(remaining);

            if (remaining === 0) {
                window.clearInterval(timer);
                timer = null;
                show();
            }
        };

        tick();

        if (overlay.hidden) {
            timer = window.setInterval(tick, TICK_MS);
        }
    };

    player.on('pause', start);
    player.on('seeked', () => {
        if (player.paused()) {
            start();
        }
    });
    player.on(['play', 'seeking', 'ended'], hide);
    player.on('vroll', (_event, data) => {
        if (data.event === 'start') {
            hide();
        }
    });
    const stop = () => {
        stopped = true;
        hide();
    };
    player.on('dispose', stop);

    return { stop };
}

/**
 * Asks the participant to pause: once the Content reaches `atSeconds`, the prompt shows while the Content plays,
 * until `isSatisfied()` reports the pause Creative has been seen. It never shows during a Creative or while paused.
 */
export function initializePausePrompt(player, prompt, { atSeconds, isSatisfied, onShow = () => {} }) {
    player.el().appendChild(prompt);
    let stopped = false;

    const update = () => {
        if (stopped) {
            return;
        }
        const shouldShow = !isSatisfied()
            && !player.paused()
            && !player.ended()
            && !isCreativePlaying(player)
            && player.currentTime() >= atSeconds;

        if (shouldShow && prompt.hidden) {
            onShow();
        }

        prompt.hidden = !shouldShow;
    };

    player.on(['timeupdate', 'play', 'pause', 'seeked', 'ended', 'vroll'], update);

    return {
        update,
        stop() {
            stopped = true;
            prompt.hidden = true;
        },
    };
}

/**
 * Plays a resolved schedule (ResolveCreativeSchedule) on an initialized Nuevo player.
 * The root holds the schedule JSON in [data-creative-schedule], the pause Creative overlay in [data-pause-creative]
 * and the pause prompt in [data-pause-prompt]. Pass `pausePromptAtSeconds: null` to leave the prompt off.
 */
export function playCreativeSchedule(root, player, { skipAfterSeconds = null, pauseDelaySeconds, pausePromptAtSeconds = null, onCountdown, onEvent = () => {} }) {
    const scheduleElement = root.querySelector('[data-creative-schedule]');
    const overlay = root.querySelector('[data-pause-creative]');
    const prompt = root.querySelector('[data-pause-prompt]');
    const status = root.querySelector('[data-player-error]');
    let pauseCreativeSeen = false;
    let pauseCreative = null;
    let pausePrompt = null;

    if (typeof player.vroll !== 'function') {
        throw new Error('The Nuevo vroll plugin did not load.');
    }

    const schedule = JSON.parse(scheduleElement.textContent);

    window.videojs.addLanguage(player.language(), {
        Advertisement: 'Creative',
        'Skip Ad': 'Skip',
        'Skip Ad in %%TIME%%': 'Skip in %%TIME%%',
    });
    const creatives = vrollCreatives(schedule.breaks, { skipAfterSeconds });
    const showPlaybackFailure = (message) => {
        if (!(status instanceof HTMLElement)) {
            console.error(message);

            return;
        }

        status.textContent = message;
        status.hidden = false;
        player.one('playing', () => {
            if (status.textContent === message) {
                status.textContent = '';
                status.hidden = true;
            }
        });
    };
    // vroll sorts by time and uses the integer part of the earliest offset to detect a preroll.
    const [first] = [...creatives].sort((a, b) => Number(a.offset) - Number(b.offset));
    const earlyPlay = first && Number.parseInt(first.offset, 10) === 0
        ? keepEarlyPlayThroughPreroll(player, first.src, showPlaybackFailure)
        : null;

    player.on('vroll', (_event, data) => onEvent(data.event, data.id));
    player.vroll(creatives);

    if (overlay instanceof HTMLElement && schedule.pause_creative) {
        pauseCreative = initializePauseCreative(player, overlay, {
            delaySeconds: pauseDelaySeconds,
            onCountdown,
            onResumeFailed: showPlaybackFailure,
            onShow: () => {
                pauseCreativeSeen = true;
                onEvent('pauseCreativeShown', schedule.pause_creative.key);
            },
            onHide: () => onEvent('pauseCreativeHidden', schedule.pause_creative.key),
        });

        if (prompt instanceof HTMLElement && pausePromptAtSeconds !== null) {
            pausePrompt = initializePausePrompt(player, prompt, {
                atSeconds: pausePromptAtSeconds,
                isSatisfied: () => pauseCreativeSeen,
                onShow: () => onEvent('pausePromptShown', null),
            });
        }
    }

    return {
        stop() {
            earlyPlay?.stop();
            pauseCreative?.stop();
            pausePrompt?.stop();
        },
    };
}
