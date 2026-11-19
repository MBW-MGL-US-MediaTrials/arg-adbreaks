import { formatTimecode } from './creative-break-marker.js';
import { isCreativePlaying, playCreativeSchedule } from './creative-schedule.js';
import { createPlaybackClock, updateContinue } from './playback-clock.js';
import { initializeScheduleTimeline } from './schedule-timeline.js';

const EVENT_LABELS = {
    start: 'started',
    completed: 'finished',
    skip: 'skipped',
    error: 'failed to play',
    pauseCreativeShown: 'shown',
    pauseCreativeHidden: 'hidden',
    pausePromptShown: 'shown',
};

/**
 * Dev preview around the shared schedule player: a program timeline, a countdown readout and a log of Creative events.
 */
export function initializeSchedulePreview(root, player) {
    const countdown = root.querySelector('[data-pause-countdown]');
    const windowResult = root.querySelector('[data-pause-window-result]');
    const windowMs = Number(root.dataset.pauseCreativeWindowSeconds) * 1000;
    const pauseCreativeLimit = Number(root.dataset.pauseCreativeLimit);
    const pauseImage = root.querySelector('[data-pause-creative] img');
    let pauseShown = false;
    let pauseAppearances = 0;
    let firstAppearanceMs = null;
    const log = root.querySelector('[data-playback-log]');
    const emptyLog = root.querySelector('[data-playback-log-empty]');
    const skipAfter = root.dataset.skipAfter;
    const promptAt = root.dataset.pausePromptAt;
    const timeline = initializeScheduleTimeline(root, player, JSON.parse(root.querySelector('[data-creative-schedule]').textContent));

    const describe = (event, id) => {
        if (event === 'pausePromptShown') {
            return `Pause prompt ${EVENT_LABELS[event]}`;
        }

        if (event === 'pauseCreativeShown' || event === 'pauseCreativeHidden') {
            return `Pause Creative ${id} ${EVENT_LABELS[event]}`;
        }

        const [, position, , order] = String(id).split('-');

        return `Break ${position}, Creative ${order} ${EVENT_LABELS[event] ?? event}`;
    };

    const clock = createPlaybackClock(performance.now());
    let waiting = false;
    const sample = (event = null) => {
        const type = event?.type;
        if (type === 'waiting') {
            waiting = true;
        } else if (type === 'playing') {
            waiting = false;
        }
        const playbackRate = player.playbackRate();
        const totals = clock.sample(performance.now(), {
            position: player.currentTime(),
            playbackRate,
            contentPlaying: Number.isFinite(playbackRate) && playbackRate > 0 && !waiting && !player.paused() && !player.seeking() && !player.ended() && !isCreativePlaying(player),
            contentStopped: ['pause', 'ended', 'waiting'].includes(type) && !player.seeking() && !isCreativePlaying(player),
            pauseVisible: false,
        });
        if (pauseShown && pauseImage?.complete && pauseImage.naturalWidth > 0) {
            firstAppearanceMs ??= totals.content_ms;
        }
        if (windowResult) {
            const result = firstAppearanceMs !== null && firstAppearanceMs <= windowMs ? 'Yes'
                : totals.content_ms > windowMs ? 'No (window elapsed)' : 'Not yet shown';
            if (windowResult.textContent !== result) {
                windowResult.textContent = result;
            }
        }
        updateContinue(root, totals.content_ms);
    };
    pauseImage?.addEventListener('load', sample);
    const timer = window.setInterval(sample, 250);
    player.on(['play', 'playing', 'pause', 'waiting', 'seeking', 'seeked', 'vroll', 'ended', 'ratechange'], sample);
    player.on('dispose', () => {
        window.clearInterval(timer);
        pauseImage?.removeEventListener('load', sample);
    });

    try {
        playCreativeSchedule(root, player, {
            skipAfterSeconds: skipAfter === undefined ? null : Number(skipAfter),
            pauseDelaySeconds: Number(root.dataset.pauseDelay),
            pauseCreativeLimit,
            pausePromptAtSeconds: promptAt === undefined ? null : Number(promptAt),
            onCountdown: (remaining) => {
                if (!countdown) {
                    return;
                }

                countdown.textContent = remaining === null
                    ? (pauseAppearances >= pauseCreativeLimit ? 'Appearance limit reached.' : 'Pause the Content to start the countdown.')
                    : remaining > 0 ? `Pause Creative in ${remaining.toFixed(1)} s` : 'Pause Creative showing';
            },
            onEvent: (event, id) => {
                timeline.onEvent(event, id);
                if (event === 'pauseCreativeShown' || event === 'pauseCreativeHidden') {
                    pauseShown = event === 'pauseCreativeShown';
                    if (pauseShown) {
                        pauseAppearances++;
                    }
                    sample();
                }

                if (!(event in EVENT_LABELS) || !log) {
                    return;
                }

                const item = document.createElement('li');
                item.className = 'flex gap-3 px-4 py-2 text-sm';
                const time = document.createElement('span');
                time.className = 'w-20 shrink-0 text-graphite-400 tabular-nums';
                time.textContent = formatTimecode(player.currentTime());
                const text = document.createElement('span');
                text.className = event === 'error' ? 'text-caution' : 'text-graphite-100';
                text.textContent = describe(event, id);
                item.append(time, text);
                log.prepend(item);
                emptyLog?.remove();
            },
        });
    } catch (error) {
        const status = root.querySelector('[data-player-error]');
        status.textContent = `${error.message} Check public/vendor/videojs-nuevo/plugins and reload.`;
        status.hidden = false;
    }
}
