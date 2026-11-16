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
export function initializePauseCreative(player, overlay, { delaySeconds, onCountdown = () => {}, onShow = () => {} }) {
    player.el().appendChild(overlay);

    let timer = null;

    const stop = () => {
        window.clearInterval(timer);
        timer = null;
        overlay.hidden = true;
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

    return { stop };
}

/**
 * Plays a resolved schedule (ResolveCreativeSchedule) on an initialized Nuevo player.
 * The root holds the schedule JSON in [data-creative-schedule] and the pause Creative overlay in [data-pause-creative].
 */
export function playCreativeSchedule(root, player, { skipAfterSeconds = null, pauseDelaySeconds, onCountdown, onEvent = () => {} }) {
    const scheduleElement = root.querySelector('[data-creative-schedule]');
    const overlay = root.querySelector('[data-pause-creative]');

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
        initializePauseCreative(player, overlay, {
            delaySeconds: pauseDelaySeconds,
            onCountdown,
            onShow: () => onEvent('pauseCreativeShown', schedule.pause_creative.key),
        });
    }
}
