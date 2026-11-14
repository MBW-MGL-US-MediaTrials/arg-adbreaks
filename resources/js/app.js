import { initializeCreativePodMarker } from './creative-pod-marker.js';
import { initializeNuevoPlayer } from './nuevo-player.js';
import { initializeTestCellEditor } from './test-cell-editor.js';

const POLL_INTERVAL_MS = 3000;

const syncRun = document.querySelector('[data-sync-run-url]');

document.querySelectorAll('[data-nuevo-player]').forEach((root) => {
    const player = initializeNuevoPlayer(root);
    const marker = root.closest('[data-creative-pod-marker]');

    if (player && marker) {
        initializeCreativePodMarker(marker, player);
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
