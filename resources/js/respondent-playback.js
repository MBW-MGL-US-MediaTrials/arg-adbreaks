import { isCreativePlaying, playCreativeSchedule } from './creative-schedule.js';
import { createPlaybackClock, updateContinue } from './playback-clock.js';

const CREATIVE_EVENTS = {
    start: 'creative_start',
    completed: 'creative_completed',
    skip: 'creative_skip',
    error: 'creative_error',
    pauseCreativeShown: 'pause_creative_shown',
    pauseCreativeHidden: 'pause_creative_hidden',
    pausePromptShown: 'pause_prompt_shown',
};

export function initializeRespondentPlayback(root, player) {
    const status = root.querySelector('[data-save-status]');
    const retry = root.querySelector('[data-retry-save]');
    const button = root.querySelector('[data-continue]');
    const overlay = root.querySelector('[data-pause-creative]');
    const image = overlay?.querySelector('img');
    const clock = createPlaybackClock(performance.now());
    const initialWatchedMs = Number(root.dataset.watchedMs);
    const autoRedirect = root.dataset.autoRedirect === 'true';
    let returnRequested = false;
    let intersectionRatio = 0;
    let imageRatio = 0;
    let appeared = false;
    let sequence = 0;
    let pending = [];
    let sending = null;
    let finishing = false;
    let creativeId = null;
    let pauseShown = false;
    let waiting = false;
    let lastCaptured = null;

    const sample = (event = null) => {
        const playbackRate = player.playbackRate();
        const totals = clock.sample(performance.now(), {
            position: player.currentTime() || 0,
            playbackRate,
            contentPlaying: Number.isFinite(playbackRate) && playbackRate > 0 && !waiting && !player.paused() && !player.seeking() && !player.ended() && !isCreativePlaying(player),
            contentStopped: ['pause', 'ended', 'waiting', 'continue'].includes(event) && !player.seeking() && !isCreativePlaying(player),
            pauseVisible: pauseShown && !overlay.hidden && image.complete && image.naturalWidth > 0
                && !document.hidden && imageRatio > 0,
        });
        updateContinue(root, initialWatchedMs + totals.content_ms);
        if (autoRedirect && !returnRequested && !button.hidden) {
            returnRequested = true;
            button.hidden = true;
            // Deferred so the finish does not run inside the sample that reached the trigger.
            Promise.resolve().then(finish);
        }

        return totals;
    };

    const capture = (event) => {
        const rect = player.el().getBoundingClientRect();
        lastCaptured = {
            sequence: ++sequence,
            event,
            ...sample(event),
            pause_creative_appeared: appeared,
            position_seconds: Math.max(0, player.currentTime() || 0),
            creative_id: creativeId,
            document_visible: !document.hidden,
            focused: document.hasFocus(),
            fullscreen: player.isFullscreen() || document.fullscreenElement === player.el(),
            intersection_ratio: intersectionRatio,
            player_width: Math.round(rect.width),
            player_height: Math.round(rect.height),
            viewport_width: window.innerWidth,
            viewport_height: window.innerHeight,
        };
        pending.push(lastCaptured);
    };

    const showSaveError = (error) => {
        status.textContent = `Playback data was not saved: ${error.message}`;
        status.hidden = false;
        retry.hidden = finishing;
    };

    const flush = async (complete = false) => {
        if (sending) {
            await sending;

            return flush(complete);
        }
        if (complete && pending.length === 0 && lastCaptured) {
            pending.push(lastCaptured);
        }

        sending = (async () => {
            let result;
            while (pending.length > 0) {
                const batch = pending.slice(0, 50);
                const response = await fetch(root.dataset.eventsUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({
                        page_id: root.dataset.pageId,
                        events: batch,
                        complete: complete && pending.length <= 50,
                    }),
                    keepalive: true,
                });
                result = await response.json();
                if (!response.ok) {
                    throw new Error(result.message || `Save failed (${response.status}). Reload if retrying does not help.`);
                }
                pending = pending.filter((event) => event.sequence > result.last_sequence);
            }
            status.hidden = true;
            retry.hidden = true;

            return result;
        })();

        try {
            return await sending;
        } finally {
            sending = null;
        }
    };

    retry.addEventListener('click', () => flush().catch(showSaveError));
    const finish = async () => {
        button.disabled = true;
        try {
            if (!finishing) {
                player.pause();
                schedulePlayback.stop();
                player.controls(false);
                capture('continue');
                finishing = true;
            }
            button.hidden ||= autoRedirect;
            const result = await flush(true);
            if (result?.completed !== true) {
                throw new Error('The finish was not confirmed. Retry Continue.');
            }
            root.querySelector('[data-survey-return]').submit();
        } catch (error) {
            showSaveError(error);
            button.textContent = 'Retry Continue';
            button.hidden = false;
            button.disabled = false;
        }
    };
    button.addEventListener('click', finish);

    const record = (event) => {
        if (!finishing) {
            capture(event);
        }
    };
    for (const event of ['play', 'playing', 'pause', 'seeking', 'seeked', 'ended', 'waiting', 'error']) {
        player.on(event, () => {
            if (event === 'waiting') {
                waiting = true;
            } else if (event === 'playing') {
                waiting = false;
            }
            record(event);
        });
    }
    player.on('ratechange', () => {
        if (!finishing) {
            sample();
        }
    });

    async function reservePauseCreative() {
        if (finishing) {
            return false;
        }
        const response = await fetch(root.dataset.pauseCreativeUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({ page_id: root.dataset.pageId }),
        });
        const result = await response.json();
        if (!response.ok) {
            throw new Error(result.message || `The pause Creative appearance was not saved (${response.status}).`);
        }

        return result.granted === true;
    }

    const schedulePlayback = playCreativeSchedule(root, player, {
        skipAfterSeconds: root.dataset.skipAfter === '' ? null : Number(root.dataset.skipAfter),
        pauseDelaySeconds: Number(root.dataset.pauseDelay),
        pauseCreativeLimit: Number(root.dataset.pauseCreativeLimit),
        reservePauseCreative,
        pausePromptAtSeconds: root.dataset.pausePromptAt === '' ? null : Number(root.dataset.pausePromptAt),
        onEvent: (event, id) => {
            if (!CREATIVE_EVENTS[event] || finishing) {
                return;
            }
            if (event === 'pauseCreativeShown') {
                pauseShown = true;
                appeared ||= image.complete && image.naturalWidth > 0;
            } else if (event === 'pauseCreativeHidden') {
                pauseShown = false;
            } else if (event === 'start') {
                creativeId = id;
            }
            capture(CREATIVE_EVENTS[event]);
            if (['completed', 'skip', 'error'].includes(event)) {
                creativeId = null;
            }
        },
    });

    image?.addEventListener('load', () => {
        if (pauseShown) {
            appeared = true;
            record('pause_creative_shown');
        }
    });
    const showImageError = () => {
        const error = root.querySelector('[data-player-error]');
        error.textContent = 'The pause Creative image could not load. Reload the page or contact the study team.';
        error.hidden = false;
        record('error');
    };
    image?.addEventListener('error', showImageError);
    if (image?.complete && image.naturalWidth === 0) {
        showImageError();
    }

    const observer = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (entry.target === player.el()) {
                intersectionRatio = entry.intersectionRatio;
            } else {
                imageRatio = entry.intersectionRatio;
            }
        }
        record('visibility');
    }, { threshold: Array.from({ length: 101 }, (_, index) => index / 100) });
    observer.observe(player.el());
    if (image) {
        observer.observe(image);
    }
    const resize = new ResizeObserver(() => record('resize'));
    resize.observe(player.el());
    document.addEventListener('visibilitychange', () => {
        record('visibility');
        if (!finishing) {
            flush().catch(showSaveError);
        }
    });
    window.addEventListener('focus', () => record('focus'));
    window.addEventListener('blur', () => record('blur'));
    window.addEventListener('resize', () => record('resize'));
    player.on('fullscreenchange', () => record('fullscreen'));
    window.addEventListener('pagehide', () => {
        if (!finishing) {
            capture('pagehide');
            flush().catch(showSaveError);
        }
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    const tick = window.setInterval(() => {
        if (!finishing) {
            sample();
        }
    }, 250);
    const heartbeat = window.setInterval(() => {
        if (!finishing) {
            capture('heartbeat');
            flush().catch(showSaveError);
        }
    }, 1000);
    player.on('dispose', () => {
        window.clearInterval(tick);
        window.clearInterval(heartbeat);
        observer.disconnect();
        resize.disconnect();
    });
    capture('ready');
}
