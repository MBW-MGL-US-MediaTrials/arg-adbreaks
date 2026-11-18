# DEC-20261118T224331Z-quartz-dome: Stream HLS through Video.js outside Apple browsers

- Status: Proposed
- Date: 2026-11-18
- Decision owner: Study owner

## Context

Vimeo playback in the Creative breaks tool buffered constantly in Edge with
both the HLS and the progressive MP4 source. The same player module
(`resources/js/nuevo-player.js`) serves the Creative breaks tool, the schedule
preview and the participant watch page, so participants would see the same
behaviour.

These measurements were taken on the owner's Mac on 2026-11-18, in headless
Microsoft Edge 157 with Video.js 8.24.0 and Nuevo 15.7.0:

- The network and Vimeo's CDN are not the bottleneck. A 6-second 1080p HLS
  segment (2.35 MB) downloads in 0.3–0.55 s, and the progressive MP4
  downloads at about 139 Mbps.
- Chromium now answers `canPlayType('application/x-mpegURL')` with `maybe`.
  Video.js defaults to `vhs.overrideNative: false`, and the browser starts
  loading the `<source>` child before Video.js initializes. Together these
  meant Content played through Edge's native HLS player. Over 40–45 s, native
  playback logged repeated `stalled` events and up to 12 s of mid-play
  waiting, swung between 240p and 1080p, and needed 1.2–2.8 s per seek.
- When Video.js HTTP Streaming (VHS) was forced, it trusted the browser's
  Network Information estimate (`navigator.connection.downlink`, 1.65 Mbps
  here). The browser caps that estimate at 10 Mbps and coarsens it, so quality
  was held at 360p even though VHS measured far higher throughput.
- Progressive MP4 seeks go back through Vimeo's uncached
  `progressive_redirect` URL. Some seeks took 9 s to more than 20 s.

## Options considered

- **Keep native HLS in Chromium:** no code change, but it caused the
  stalls described above.
- **Use VHS everywhere, including Safari and iOS:** one engine on every
  platform. iPhone Safari depends on Apple's native HLS (Media Source
  Extensions are limited there), and Safari's native HLS is mature, so the
  risk is not justified.
- **Use VHS everywhere except Safari and iOS, with throughput measured by
  VHS itself:** fixes the Chromium and Firefox path and leaves Apple's path
  unchanged.
- **Add hls.js or change Vimeo settings:** hls.js adds a dependency and a
  second streaming engine beside the one already bundled with Video.js.
  Vimeo already serves a standard 240p–1080p ladder with 6-second segments,
  so no Vimeo setting addresses the client-side cause.
- **Make progressive MP4 the default:** its seeks are the least reliable,
  and it has no adaptive bitrate.

## Decision

Outside Safari and iOS, the shared player sets
`html5.vhs.overrideNative: true`, `nativeAudioTracks: false` and
`nativeVideoTracks: false`. It also sets
`html5.vhs.useNetworkInformationApi: false`, so VHS chooses renditions from
its own segment throughput measurements. Before Video.js initializes, the
player removes the `<source>` children, resets the element and passes them to
Video.js as `sources`. Otherwise Video.js keeps the browser's in-progress
native load and never consults VHS. Safari and iOS keep native HLS and
their `<source>` markup. The Nuevo vendor files are unchanged.

Progressive MP4 stays available as a source in the development tools, with
its seek weakness documented. Choosing renditions by device pixel ratio
(`useDevicePixelRatio`) is deferred until sharpness is checked on real
screens.

## Consequences

- With the change, the Creative breaks page in headless Edge played 45 s of
  Content with no stalls and no dropped frames, and buffered about 60 s
  ahead. VHS estimated 10–60 Mbps and picked 540p for the 832 px player.
  Median seek time was about 1.2 s. Occasional 3–10 s seeks matched Vimeo
  CDN first-byte delays on cold segments, including one 7.9 s
  rendition-playlist fetch.
- In the schedule preview, preroll and mid-roll Creative pods played through
  VHS and Content resumed afterwards, the same as before the change.
- Nuevo's vroll plugin loses the preroll if playback starts before vroll has
  swapped in the preroll Creative, about 1 s after load. This also happens
  without this change. Because VHS delivers metadata about 200 ms sooner, a
  very early play is slightly more likely to hit it. This needs its own fix.
- Not yet verified: Safari, iOS, Firefox, a headed Edge or Chrome session,
  and the participant watch page end to end. The owner should confirm
  smoothness in Edge on the Creative breaks page.
- The Creative breaks tool still reloads the page after each mark, edit or
  delete, which restarts the stream. That is handled separately.

Sources: [VHS options `overrideNative` and
`useNetworkInformationApi`](https://github.com/videojs/http-streaming#options),
[MDN `NetworkInformation.downlink`](https://developer.mozilla.org/en-US/docs/Web/API/NetworkInformation/downlink).
