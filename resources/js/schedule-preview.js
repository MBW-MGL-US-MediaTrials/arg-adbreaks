import { formatTimecode } from './creative-pod-marker.js';
import { playCreativeSchedule } from './creative-schedule.js';
import { initializeScheduleTimeline } from './schedule-timeline.js';

const EVENT_LABELS = {
    start: 'started',
    completed: 'finished',
    skip: 'skipped',
    error: 'failed to play',
    pauseCreativeShown: 'shown',
    pausePromptShown: 'shown',
};

/**
 * Dev preview around the shared schedule player: a program timeline, a countdown readout and a log of Creative events.
 */
export function initializeSchedulePreview(root, player) {
    const countdown = root.querySelector('[data-pause-countdown]');
    const log = root.querySelector('[data-playback-log]');
    const emptyLog = root.querySelector('[data-playback-log-empty]');
    const skipAfter = root.dataset.skipAfter;
    const promptAt = root.dataset.pausePromptAt;
    const timeline = initializeScheduleTimeline(root, player, JSON.parse(root.querySelector('[data-creative-schedule]').textContent));

    const describe = (event, id) => {
        if (event === 'pausePromptShown') {
            return `Pause prompt ${EVENT_LABELS[event]}`;
        }

        if (event === 'pauseCreativeShown') {
            return `Pause Creative ${id} ${EVENT_LABELS[event]}`;
        }

        const [, position, , order] = String(id).split('-');

        return `Pod ${position}, Creative ${order} ${EVENT_LABELS[event] ?? event}`;
    };

    try {
        playCreativeSchedule(root, player, {
            skipAfterSeconds: skipAfter === undefined ? null : Number(skipAfter),
            pauseDelaySeconds: Number(root.dataset.pauseDelay),
            pausePromptAtSeconds: promptAt === undefined ? null : Number(promptAt),
            onCountdown: (remaining) => {
                if (!countdown) {
                    return;
                }

                countdown.textContent = remaining === null
                    ? 'Pause the Content to start the countdown.'
                    : remaining > 0 ? `Pause Creative in ${remaining.toFixed(1)} s` : 'Pause Creative showing';
            },
            onEvent: (event, id) => {
                timeline.onEvent(event, id);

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
