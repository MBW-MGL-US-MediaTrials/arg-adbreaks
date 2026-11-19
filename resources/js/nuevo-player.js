const playbackErrors = {
    1: 'Playback was interrupted. Try playing the video again.',
    2: 'The video could not be loaded. Check the connection or sync the catalog to refresh the playback link.',
    3: 'The browser could not decode this video.',
    4: 'No compatible playback source was found. Try another source or sync the catalog to refresh the playback link.',
};

/**
 * Chromium now reports native HLS support, which stalls on Vimeo streams, so every browser except Apple's uses
 * Video.js HTTP Streaming. Its own throughput measurements replace the coarse Network Information estimate,
 * which otherwise holds quality at the lowest renditions. See DEC-20261118T224331Z-quartz-dome.
 *
 * @param {{ isAppleNativeHls: boolean }} browser
 * @returns {{ vhs: { overrideNative: boolean, useNetworkInformationApi: boolean }, nativeAudioTracks: boolean, nativeVideoTracks: boolean }}
 */
export function streamingOptions({ isAppleNativeHls }) {
    return {
        vhs: {
            overrideNative: !isAppleNativeHls,
            useNetworkInformationApi: false,
        },
        nativeAudioTracks: isAppleNativeHls,
        nativeVideoTracks: isAppleNativeHls,
    };
}

/**
 * The browser starts loading `<source>` children before Video.js runs, and Video.js then keeps that native load
 * instead of choosing a source handler. Removing them and resetting the element lets Video.js HTTP Streaming take over.
 *
 * @returns {Array<{ src: string, type: string }>|undefined}
 */
function detachNativeSources(video) {
    const sourceElements = [...video.querySelectorAll('source')];

    if (sourceElements.length === 0) {
        return undefined;
    }

    const sources = sourceElements.map((source) => ({ src: source.src, type: source.type }));
    sourceElements.forEach((source) => source.remove());
    video.load();

    return sources;
}

/**
 * @returns {object|null} The Video.js player, or null when it could not start (the reason is shown in the root).
 */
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

        return null;
    }

    if (!(status instanceof HTMLElement)) {
        console.error('The player error message element is missing.');

        return null;
    }

    if (typeof window.videojs !== 'function') {
        showError('Video.js did not load. Check the local player files and reload this page.');

        return null;
    }

    if (typeof window.nuevoLicenseKey !== 'string' || window.nuevoLicenseKey.trim() === '') {
        showError('The Nuevo license did not load. Check NUEVO_LICENSE_KEY for this site and reload.');

        return null;
    }

    let player;
    const isAppleNativeHls = Boolean(window.videojs.browser?.IS_ANY_SAFARI || window.videojs.browser?.IS_IOS);
    const sources = isAppleNativeHls ? undefined : detachNativeSources(video);

    try {
        player = window.videojs(video, {
            // The templates omit native controls so Play cannot race the source reset above.
            controls: true,
            fluid: true,
            html5: streamingOptions({ isAppleNativeHls }),
            license: window.nuevoLicenseKey,
            preload: 'metadata',
            sources,
        });

        if (typeof player.nuevo !== 'function') {
            player.dispose();
            showError('Nuevo did not load. Check the local plugin file and reload this page.');

            return null;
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

        return player;
    } catch {
        player?.dispose();
        showError('The player could not be initialized. Check the Video.js and Nuevo files, then reload.');

        return null;
    }
}
