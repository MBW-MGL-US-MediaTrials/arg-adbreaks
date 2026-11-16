const TICK_MS = 100;

/**
 * Nuevo's vroll plugin marks the player with this class while it plays a Creative. The name is Nuevo's; keep it behind this helper.
 */
export function isCreativePlaying(player) {
    return player.hasClass('vjs-ad-playing');
}

/**
 * Builds the vroll list: Creatives that share a pod time play back to back, in lineup order.
 */
export function vrollCreatives(pods, { skipAfterSeconds = null } = {}) {
    return pods.flatMap((pod) =>
        pod.creatives.map((creative, index) => ({
            id: `pod-${pod.position}-creative-${index + 1}`,
            src: creative.sources[0].src,
            type: creative.sources[0].type,
            offset: pod.at_seconds,
            ...(skipAfterSeconds === null ? {} : { skip: skipAfterSeconds }),
        })),
    );
}

/**
 * Shows the pause Creative once the Content has stayed paused for `delaySeconds`, and hides it as soon as playback resumes or seeks.
 * `onCountdown` receives the seconds remaining, 0 when the image is showing, or null when no countdown is running.
 */
export function initializePauseCreative(player, overlay, { delaySeconds, onCountdown = () => {}, onShow = () => {}, onHide = () => {} }) {
    player.el().appendChild(overlay);

    let timer = null;

    const stop = () => {
        window.clearInterval(timer);
        timer = null;
        const wasShowing = !overlay.hidden;
        overlay.hidden = true;
        if (wasShowing) {
            onHide();
        }
        onCountdown(null);
    };

    const start = () => {
        stop();

        if (!player.paused() || player.ended() || player.seeking() || isCreativePlaying(player)) {
            return;
        }

        const startedAt = performance.now();
        const tick = () => {
            const remaining = Math.max(0, delaySeconds - (performance.now() - startedAt) / 1000);
            onCountdown(remaining);

            if (remaining === 0) {
                window.clearInterval(timer);
                timer = null;
                overlay.hidden = false;
                onShow();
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
    player.on(['play', 'seeking', 'ended'], stop);
    player.on('vroll', (_event, data) => {
        if (data.event === 'start') {
            stop();
        }
    });
    player.on('dispose', stop);

    return { stop };
}

/**
 * Asks the participant to pause: once the Content reaches `atSeconds`, the prompt shows while the Content plays,
 * until `isSatisfied()` reports the pause Creative has been seen. It never shows during a Creative or while paused.
 */
export function initializePausePrompt(player, prompt, { atSeconds, isSatisfied, onShow = () => {} }) {
    player.el().appendChild(prompt);

    const update = () => {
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

    return { update };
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
    let pauseCreativeSeen = false;
    let pauseCreative = null;

    if (typeof player.vroll !== 'function') {
        throw new Error('The Nuevo vroll plugin did not load.');
    }

    const schedule = JSON.parse(scheduleElement.textContent);

    window.videojs.addLanguage(player.language(), {
        Advertisement: 'Creative',
        'Skip Ad': 'Skip',
        'Skip Ad in %%TIME%%': 'Skip in %%TIME%%',
    });
    player.on('vroll', (_event, data) => onEvent(data.event, data.id));
    player.vroll(vrollCreatives(schedule.pods, { skipAfterSeconds }));

    if (overlay instanceof HTMLElement && schedule.pause_creative) {
        pauseCreative = initializePauseCreative(player, overlay, {
            delaySeconds: pauseDelaySeconds,
            onCountdown,
            onShow: () => {
                pauseCreativeSeen = true;
                onEvent('pauseCreativeShown', schedule.pause_creative.key);
            },
            onHide: () => onEvent('pauseCreativeHidden', schedule.pause_creative.key),
        });

        if (prompt instanceof HTMLElement && pausePromptAtSeconds !== null) {
            initializePausePrompt(player, prompt, {
                atSeconds: pausePromptAtSeconds,
                isSatisfied: () => pauseCreativeSeen,
                onShow: () => onEvent('pausePromptShown', null),
            });
        }
    }

    return {
        stop() {
            pauseCreative?.stop();
            if (prompt instanceof HTMLElement) {
                prompt.hidden = true;
            }
        },
    };
}
