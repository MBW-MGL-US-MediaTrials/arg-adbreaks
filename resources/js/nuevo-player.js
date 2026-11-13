const playbackErrors = {
    1: 'Playback was interrupted. Try playing the video again.',
    2: 'The video could not be loaded. Check the connection or sync the catalog to refresh the playback link.',
    3: 'The browser could not decode this video.',
    4: 'No compatible playback source was found. Try another source or sync the catalog to refresh the playback link.',
};

export function initializeNuevoPlayer(root) {
    const video = root.querySelector('video');
    const status = root.querySelector('[data-player-error]');

    const showError = (message) => {
        if (!(status instanceof HTMLElement)) {
            console.error(message);

            return;
        }

        status.textContent = message;
        status.hidden = false;
    };

    if (!(video instanceof HTMLVideoElement)) {
        showError('The player video element is missing.');

        return;
    }

    if (!(status instanceof HTMLElement)) {
        console.error('The player error message element is missing.');

        return;
    }

    if (typeof window.videojs !== 'function') {
        showError('Video.js did not load. Check the local player files and reload this page.');

        return;
    }

    if (typeof window.nuevoLicenseKey !== 'string' || window.nuevoLicenseKey.trim() === '') {
        showError('The Nuevo license did not load. Check NUEVO_LICENSE_KEY for this site and reload.');

        return;
    }

    let player;

    try {
        player = window.videojs(video, {
            controls: true,
            fluid: true,
            license: window.nuevoLicenseKey,
            preload: 'metadata',
        });

        if (typeof player.nuevo !== 'function') {
            player.dispose();
            showError('Nuevo did not load. Check the local plugin file and reload this page.');

            return;
        }

        player.nuevo();
        player.on('error', () => {
            const errorCode = player.error()?.code;
            showError(playbackErrors[errorCode] ?? 'Playback failed. Try another source or sync the catalog to refresh the playback link.');
        });
        player.one('loadedmetadata', () => {
            status.hidden = true;
            status.textContent = '';
        });
    } catch {
        player?.dispose();
        showError('The player could not be initialized. Check the Video.js and Nuevo files, then reload.');
    }
}
