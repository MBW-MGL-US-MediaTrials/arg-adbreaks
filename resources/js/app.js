import { initializeCreativePodMarker } from './creative-pod-marker.js';
import { initializeNuevoPlayer } from './nuevo-player.js';

const POLL_INTERVAL_MS = 3000;

const syncRun = document.querySelector('[data-sync-run-url]');

document.querySelectorAll('[data-nuevo-player]').forEach((root) => {
    const player = initializeNuevoPlayer(root);
    const marker = root.closest('[data-creative-pod-marker]');

    if (player && marker) {
        initializeCreativePodMarker(marker, player);
    }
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
