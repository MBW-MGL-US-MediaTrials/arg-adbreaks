import { initializeCreativeBreakMarker } from './creative-break-marker.js';
import { initializeNuevoPlayer } from './nuevo-player.js';
import { initializeSchedulePreview } from './schedule-preview.js';
import { initializeCreativeLineupEditor } from './creative-lineup-editor.js';
import { initializeRespondentPlayback } from './respondent-playback.js';
import { initializeRespondentTool } from './respondent-tool.js';
import { initializePortalExplorer } from './portal-explorer.js';

const POLL_INTERVAL_MS = 3000;

const syncRun = document.querySelector('[data-sync-run-url]');

document.querySelectorAll('[data-nuevo-player]').forEach((root) => {
    const player = initializeNuevoPlayer(root);
    const marker = root.closest('[data-creative-break-marker]');

    const preview = root.closest('[data-schedule-preview]');
    const respondent = root.closest('[data-respondent-playback]');

    if (player && marker) {
        initializeCreativeBreakMarker(marker, player);
    }

    if (player && preview) {
        initializeSchedulePreview(preview, player);
    }

    if (player && respondent) {
        try {
            initializeRespondentPlayback(respondent, player);
        } catch (error) {
            const status = root.querySelector('[data-player-error]');
            status.textContent = `Playback could not start: ${error.message} Reload the page or contact the study team.`;
            status.hidden = false;
        }
    }
});

document.querySelectorAll('[data-respondent-tool]').forEach(initializeRespondentTool);
document.querySelectorAll('[data-explorer]').forEach(initializePortalExplorer);
document.querySelectorAll('[data-creative-lineup-editor]').forEach(initializeCreativeLineupEditor);

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});

document.querySelectorAll('input[type="file"][data-submit-on-choose]').forEach((input) => {
    input.addEventListener('change', () => {
        if (input.files.length > 0) {
            input.form.requestSubmit();
        }
    });
});

if (syncRun) {
    const poll = async () => {
        try {
            const response = await fetch(syncRun.dataset.syncRunUrl, { headers: { Accept: 'application/json' } });

            if (response.ok && !(await response.json()).in_progress) {
                window.location.reload();

                return;
            }
        } catch {
            // A dropped request is retried on the next interval.
        }

        window.setTimeout(poll, POLL_INTERVAL_MS);
    };

    window.setTimeout(poll, POLL_INTERVAL_MS);
}
