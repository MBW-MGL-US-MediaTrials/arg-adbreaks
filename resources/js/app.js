import { initializeCreativePodMarker } from './creative-pod-marker.js';
import { initializeNuevoPlayer } from './nuevo-player.js';
import { initializeSchedulePreview } from './schedule-preview.js';
import { initializeTestCellEditor } from './test-cell-editor.js';

const POLL_INTERVAL_MS = 3000;

const syncRun = document.querySelector('[data-sync-run-url]');

document.querySelectorAll('[data-nuevo-player]').forEach((root) => {
    const player = initializeNuevoPlayer(root);
    const marker = root.closest('[data-creative-pod-marker]');

    const preview = root.closest('[data-schedule-preview]');

    if (player && marker) {
        initializeCreativePodMarker(marker, player);
    }

    if (player && preview) {
        initializeSchedulePreview(preview, player);
    }
});

document.querySelectorAll('[data-test-cell-editor]').forEach(initializeTestCellEditor);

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
