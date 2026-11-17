import { formatTimecode } from './creative-break-marker.js';
import { isCreativePlaying } from './creative-schedule.js';

/** Width given to a Creative whose length is not known until it plays. */
const UNKNOWN_CREATIVE_SECONDS = 15;

/**
 * Lays the schedule out as one program: Content runs between breaks, and each break's Creatives sit between the Content either side.
 * Content segments carry their Content range; Creative segments carry the vroll id.
 */
export function programSegments(breaks, contentDurationSeconds, creativeLengths = {}) {
    const segments = [];
    let programTime = 0;
    let contentFrom = 0;

    const addContent = (to) => {
        if (to > contentFrom) {
            segments.push({ kind: 'content', start: programTime, length: to - contentFrom, from: contentFrom, to });
            programTime += to - contentFrom;
        }

        contentFrom = to;
    };

    for (const creativeBreak of breaks) {
        addContent(Math.min(creativeBreak.at_seconds, contentDurationSeconds));

        creativeBreak.creatives.forEach((creative, index) => {
            const id = `break-${creativeBreak.position}-creative-${index + 1}`;
            const known = creativeLengths[id] ?? creative.duration_seconds;
            const length = known ?? UNKNOWN_CREATIVE_SECONDS;

            segments.push({
                kind: 'creative', id, at: creativeBreak.at_seconds, start: programTime, length, lengthKnown: known !== null,
                position: creativeBreak.position, order: index + 1, count: creativeBreak.creatives.length, title: creative.title,
            });
            programTime += length;
        });
    }

    addContent(contentDurationSeconds);

    return { segments, total: programTime };
}

/**
 * Where Content time `seconds` falls in the program: the Content time plus every Creative already behind it. A Creative is
 * behind once it has finished (`finishedIds`) or its break time has passed, so the playhead waits in front of a break until it plays.
 */
export function programTimeForContent(segments, seconds, finishedIds = new Set()) {
    const creativesBehind = segments
        .filter((segment) => segment.kind === 'creative' && (finishedIds.has(segment.id) || segment.at < seconds))
        .reduce((sum, segment) => sum + segment.length, 0);

    return seconds + creativesBehind;
}

/**
 * Draws the program timeline under the preview player and moves a playhead through it: Content, each break's Creatives
 * in order, and which ones played or were skipped. Rows in the schedule list with a matching [data-timeline-item] are
 * marked while their Creative plays.
 */
export function initializeScheduleTimeline(root, player, schedule) {
    const track = root.querySelector('[data-timeline-track]');
    const playhead = root.querySelector('[data-timeline-playhead]');
    const programReadout = root.querySelector('[data-timeline-program]');
    const nowReadout = root.querySelector('[data-timeline-now]');

    if (!track || !playhead) {
        return { onEvent: () => {} };
    }

    const creativeLengths = {};
    const creativeStates = {};
    let contentDuration = Number(root.dataset.contentDuration) || null;
    let activeCreativeId = null;
    let layout = null;
    let lastContentTime = 0;

    const render = () => {
        if (contentDuration === null) {
            return;
        }

        layout = programSegments(schedule.breaks, contentDuration, creativeLengths);
        track.querySelectorAll('[data-timeline-segment]').forEach((element) => element.remove());

        for (const segment of layout.segments) {
            const block = document.createElement('div');
            block.dataset.timelineSegment = segment.kind;
            block.style.left = `${(segment.start / layout.total) * 100}%`;
            block.style.width = `${(segment.length / layout.total) * 100}%`;

            if (segment.kind === 'content') {
                block.className = 'schedule-timeline-segment schedule-timeline-content';
                block.title = `Content ${formatTimecode(segment.from)} – ${formatTimecode(segment.to)}`;
                block.textContent = 'Content';
            } else {
                block.className = 'schedule-timeline-segment schedule-timeline-creative';
                block.dataset.creativeId = segment.id;
                block.dataset.state = creativeStates[segment.id] ?? 'upcoming';
                block.dataset.lengthKnown = String(segment.lengthKnown);
                block.title = `Break ${segment.position}, Creative ${segment.order} of ${segment.count}: ${segment.title}`
                    + (segment.lengthKnown ? ` (${formatTimecode(segment.length)})` : ' (length unknown until it plays)');
                block.textContent = `P${segment.position}·${segment.order}`;
            }

            track.insertBefore(block, playhead);
        }
    };

    const markRows = () => {
        root.querySelectorAll('[data-timeline-item]').forEach((row) => {
            row.toggleAttribute('data-active', row.dataset.timelineItem === activeCreativeId);
        });
        track.querySelectorAll('[data-creative-id]').forEach((block) => {
            block.dataset.state = block.dataset.creativeId === activeCreativeId ? 'playing' : (creativeStates[block.dataset.creativeId] ?? 'upcoming');
        });
    };

    const tick = () => {
        window.requestAnimationFrame(tick);

        const creativeMode = isCreativePlaying(player);

        if (!creativeMode && contentDuration === null && Number.isFinite(player.duration()) && player.duration() > 0) {
            contentDuration = player.duration();
            render();
        }

        if (!layout) {
            return;
        }

        let programTime;
        const segment = activeCreativeId ? layout.segments.find((candidate) => candidate.id === activeCreativeId) : null;

        if (creativeMode && segment && !segment.lengthKnown && Number.isFinite(player.duration()) && player.duration() > 0) {
            creativeLengths[segment.id] = player.duration();
            render();
            markRows();

            return;
        }

        if (creativeMode && segment) {
            const elapsed = player.currentTime();
            programTime = segment.start + Math.min(elapsed, segment.length);
            nowReadout.textContent = `Break ${segment.position}, Creative ${segment.order} of ${segment.count} · ${formatTimecode(elapsed)}`;
        } else if (creativeMode) {
            programTime = programTimeForContent(layout.segments, lastContentTime, new Set(Object.keys(creativeStates)));
        } else {
            lastContentTime = player.currentTime();
            programTime = programTimeForContent(layout.segments, lastContentTime, new Set(Object.keys(creativeStates)));
            nowReadout.textContent = `Content · ${formatTimecode(lastContentTime)}`;
        }

        programTime = Math.min(programTime, layout.total);
        playhead.style.left = `${(programTime / layout.total) * 100}%`;
        programReadout.textContent = `${formatTimecode(programTime)} / ${formatTimecode(layout.total)}`;
    };

    render();
    window.requestAnimationFrame(tick);

    return {
        onEvent: (event, id) => {
            if (event === 'start') {
                activeCreativeId = id;
            } else if (['completed', 'skip', 'error'].includes(event)) {
                creativeStates[id] = { completed: 'played', skip: 'skipped', error: 'failed' }[event];
                activeCreativeId = activeCreativeId === id ? null : activeCreativeId;
            } else {
                return;
            }

            markRows();
        },
    };
}
