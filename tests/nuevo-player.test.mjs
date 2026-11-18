import assert from 'node:assert/strict';
import test from 'node:test';
import { streamingOptions } from '../resources/js/nuevo-player.js';

test('non-Apple browsers stream HLS through Video.js using measured throughput', () => {
    assert.deepEqual(streamingOptions({ isAppleNativeHls: false }), {
        vhs: { overrideNative: true, useNetworkInformationApi: false },
        nativeAudioTracks: false,
        nativeVideoTracks: false,
    });
});

test('Safari and iOS keep native HLS and native tracks', () => {
    const options = streamingOptions({ isAppleNativeHls: true });

    assert.equal(options.vhs.overrideNative, false);
    assert.equal(options.nativeAudioTracks, true);
    assert.equal(options.nativeVideoTracks, true);
});
