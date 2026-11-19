# Vimeo and Nuevo integration handoff

## Status and source

This document records an owner-supplied agent handoff from the earlier
`va_nr_26` application. The source agent reported inspecting its Vimeo client,
catalog scanner and synchronization, Nuevo initializer, asset loading, license
endpoint, CSP, and catalog tests. Those findings have not been independently
verified in this repository.

Carry forward integration knowledge, not the old application architecture.
This repository implements the server-side Vimeo API client and catalog
synchronization described below, plus the development-only Creative breaks page
(`/dev/creative-breaks`), where the Content scrub player now lives.
Participant playback now reuses the same schedule player through the survey
APIs and a minimal watch page, entered from and returned to the survey as in
[DEC-20261118T142919Z-basalt-walkway](decisions/DEC-20261118T142919Z-basalt-walkway.md).
Its controls and configurable Continue delay (five seconds by default) are provisional
([decision 0010](decisions/0010-media-experience-proof-of-concept.md)); the final
completion trigger remains open.

## Project baseline

- Direct Vimeo-hosted playback using Video.js with Nuevo, not Vimeo's iframe.
- Broad participant support on macOS, Windows, iPhone/iOS, and Android where
  the player and media formats support them; representative testing rather
  than an exhaustive device/browser cross-product.
- Development and administration tools remain laptop-only.
- No Chromecast, AirPlay, TV connection gates, casting SDKs, or receivers.
- Creative break and test-cell ownership is recorded in
  [decision 0001](decisions/0001-creative-pod-and-test-cell-model.md).
- Verify a browser/OS matrix; do not promise universal format compatibility.

The owner's platform scope is recorded in
[decision 0004](decisions/0004-participant-platform-coverage.md). Record actual
browser versions and operating systems during QA; do not infer playback
compatibility from player documentation alone.

## Vimeo API

### Server-side access

This repository uses Laravel's HTTP client without a Vimeo PHP SDK:

- Base URL: `https://api.vimeo.com`.
- Bearer token from environment-backed `VIMEO_ACCESS_TOKEN` configuration.
- Accept header: `application/vnd.vimeo.*+json;version=3.4`.
- Five-second connection timeout and twenty-second request timeout.
- Bounded retries for GET connection failures and server errors.
- Explicit errors for missing credentials and unsuccessful requests.

The current Vimeo documentation requires `public`, `private`, and `video_files`
scopes to retrieve playback links. Check account entitlements and video privacy
settings as well. `/oauth/verify` can report granted scopes. Uploads and video
replacement are outside the initial milestone.

Keep the API bearer token out of HTML, JavaScript, source control, logs, and
client-visible errors. Playback URLs necessarily reach the browser; the API
token must not.

### Discovery and identity

`VimeoCatalogScanner` recursively traverses two explicitly configured folders:
`VIMEO_CONTENT_FOLDER_URI` and `VIMEO_CREATIVE_FOLDER_URI`. Each video inherits
its kind from its configured root, regardless of folder names.

1. Fetch root folder metadata.
2. Fetch `{folder_uri}/items` with `per_page=100`.
3. Recurse into `folder` items and collect `video` items.
4. Follow `paging.next` until exhausted.

Folder URIs have the shape `/users/{user_id}/projects/{project_id}`. The scanner
requests identity, name, duration, processing status, and modification time
from folder items. After discovery, it retrieves `play` for HLS and progressive
MP4 links using `/videos?uris=...` in groups of up to 50. It matches results by
video URI and fails the sync if a discovered video is omitted from a batch.
Pagination links are followed only when they remain on `api.vimeo.com`.

Use the Vimeo video ID as stable provider identity, never a title, filename,
folder, slug, or delivery URL. Repeated imports should update rather than
duplicate assets.

The sync preserves the application-owned display title and active state.
Vimeo-owned name, folder path, duration, processing status, modification time,
and source URLs are refreshed. The Content/Creative kind follows the configured
root, including nested folders. Folder renames do not change classification.
Both roots must be configured and distinct; a duplicate video across catalog
locations is an explicit discovery error, not an arbitrary classification.

Discovery of both roots must finish successfully before any database changes.
Malformed item lists and missing pagination metadata fail discovery rather
than being treated as an empty folder.
Missing assets are retained and flagged so they are not confused with entries
currently present in Vimeo.

`MediaAssetSeeder` restores the committed catalog CSV without Vimeo access
([decision 0005](decisions/0005-reproducible-study-setup.md)). Import from
Vimeo with **Sync with Vimeo** on `/dev/catalog`, which starts during HTTP
request termination without a queue worker and shows its result, or with
`php artisan media:sync`. Both rewrite the CSV. Keep expiring playback links
out of committed data;
[decision 0006](decisions/0006-ordered-csv-seeds-and-playback-refresh.md) has
`migrate --seed` refresh them for seeded assets after restoring setup.

### Sources and lifetime

The shared playback parser reads `play.hls.link` and `play.progressive`. It selects the
progressive MP4 with the greatest numeric `height`, and stores that file's
`rendition`. The source rows store `application/x-mpegURL` for HLS and
`video/mp4` for progressive MP4.
HLS is the preferred source when available; the progressive MP4 is marked as
the default when HLS is absent.

Highest resolution is not necessarily the right default: evaluate startup
time, bandwidth, and adaptive streaming. The selected fields follow Vimeo's
[current video file links documentation](https://developer.vimeo.com/api/files/video-links).
Playback links can expire. Each source stores the corresponding
`link_expiration_time` when Vimeo supplies it. Invoke
`php artisan media:refresh-playback --scheduled` directly once per hour. It
renews links on a 12-hour cadence after success and retries hourly after
failure, without rescanning Vimeo folders or changing the seed CSV. See the
[deployment setup](../README.md#reproducible-study-setup).

The source separately retrieved `play.dash.link` for Chromecast and treated it
as expiring after 24 hours. That is a source-project assumption, not a guarantee
about every Vimeo URL. Do not port casting-specific refresh machinery.

Retain Vimeo identity so delivery URLs can be refreshed. Signed URLs are not
durable asset identity. Explicitly handle processing, missing renditions,
permission failures, expiration, rate limits, and upstream outages. Metadata
success alone does not prove playback readiness.

## Video.js and Nuevo

### Licensing and assets

Nuevo is proprietary and domain-licensed. Obtain an authorized distribution and
confirm coverage for deployment and development hostnames. Do not reuse the
earlier project's license or vendor files without authorization.

The inspected distribution reportedly bundled Nuevo 15.2.5 with Video.js
8.23.9. This repository uses the owner-supplied Nuevo 15.7.0 with Video.js
8.24.0. The files live in `public/vendor/videojs-nuevo/`, and the license
endpoint is `GET /nuevo/license`
([decision 0007](decisions/0007-nuevo-vendor-files-and-license.md)).
The URL intentionally has no `.js` extension: the deployment's Nginx
static-file handling otherwise bypasses Laravel. The response is still
JavaScript, and all players resolve it through the `nuevo.license` named route.

Serve authorized prebuilt vendor assets locally and leave them unmodified.
Keep application JavaScript and CSS separate and build them through Vite.
Production must not depend on a running Vite development server.

### Small integration boundary

Keep skin CSS, the license script, Video.js runtime, Nuevo runtime, and the
application initializer distinct. Initialize in this order:

1. Make the license value, Video.js, and Nuevo plugin available.
2. Create the player with the license option required by the distribution.
3. Initialize Nuevo.
4. Assign a source with an explicit MIME type.
5. Attach application behavior separately.

Validate the player element, `window.videojs`, the license value, and
`player.nuevo`; missing dependencies must produce explicit errors. Reuse this
small boundary rather than copying the old participant playback runtime.

The development scrub page uses the `license` Video.js initialization option
and then calls `player.nuevo()` without plugin-specific options. This setup,
including the requirement to load the Video.js and Nuevo scripts in `<body>`,
is documented by [Nuevo Player Setup](https://www.nuevodevel.com/nuevo/doc).
The page's `vjs-fluid`, `controls`, and `playsinline` attributes follow that
setup. Do not add other Nuevo options unless a feature needs them.

Creative breaks use the vroll plugin
([decision 0009](decisions/0009-creative-playback-and-pause-creative.md)),
documented on [Vroll advertising system](https://www.nuevodevel.com/nuevo/showcase/vroll).
The app passes `player.vroll(list)` one item per Creative with these fields:

- `src` and `type`: the Creative's first resolved source and its MIME type.
- `offset`: the break's time in seconds. Items with the same offset play back to
  back as one break.
- `id`: `break-{position}-creative-{n}`, returned in `vroll` events.
- `skip`: seconds before the skip button activates, only when skip is on.

The docs list `href` as required, but the app omits it and `title`. Without
`href`, vroll disables its click blocker, so a Creative opens nothing. The
`vroll` event's `event` field reports `start`, `skip`, `completed` and
`error`, among others. The labels "Advertisement", "Skip Ad" and
"Skip Ad in %%TIME%%" pass through `player.localize`, so the app replaces them
with `videojs.addLanguage`.

A preroll (the earliest break when its offset truncates to 0 seconds) is loaded by vroll on the Content's first
`loadeddata`, through `player.src()`. In Nuevo 15.7.0 (read from the
minified `plugins/vroll.js`, so not a documented API), that swap aborts any
playback the viewer already started, and vroll calls `play()` again only
for `preload="none"` or a mobile user agent. On desktop an early Play was
therefore dropped and the player stayed paused at 0.
`keepEarlyPlayThroughPreroll` in `resources/js/creative-schedule.js` starts
the preroll when Play came before the swap, unless the viewer paused first.
If the replay request is rejected without a media error, the player prompts
the viewer to press Play again.

The source license endpoint safely serialized JavaScript defining
`window.licenseKey`, set a JavaScript content type, disabled caching, and failed
on missing configuration. The browser-visible player license is distinct from
the secret Vimeo API token. Verify the supplied distribution's requirements.

### Ad-blocker check

On 2026-11-16 the schedule preview (`/dev/preview`, Big Buck Bunny with test
cell `test1`, two breaks and a pause Creative) was checked for #22. Nothing on
the page was blocked or hidden, and no wrapping or renaming is needed.

- **Extensions in Chromium 159**: none, uBlock Origin Lite 2026.1110.1816 in
  its default Optimal mode and in Complete mode, and AdBlock 6.53.0. In each
  run both breaks played and could be skipped, the Content resumed after each
  break, and the pause Creative appeared. No app or Vimeo request was blocked.
- **Controls**: each run also requested
  `pagead2.googlesyndication.com/pagead/js/adsbygoogle.js` and added an element
  with EasyList bait names (`#ad_banner`, `.AdSense`). Every blocker blocked or
  redirected the request. AdBlock and uBlock Origin Lite in Complete mode hid
  the element. Optimal mode does not apply generic hiding rules.
- **Full uBlock Origin**: current Chromium cannot load Manifest V2 extensions,
  so its default lists (uBlock filters, badware, privacy, quick fixes, unbreak,
  EasyList, EasyPrivacy and the URLhaus list) and AdBlock's lists (EasyList,
  ABP anti-circumvention and Acceptable Ads) were run with the Ghostery
  filter engine. The engine ran against all 140 page requests and the 213
  classes and 142 IDs in the player while a Creative played and while the pause
  Creative showed, including `vjs-ad-playing`, `vast-skip-button` and
  `adSkipButton`. Only the control request matched. The two hiding rules the
  engine returned (`.vjs-overlay.size-300x250` and a `zergnet-widget` ID
  prefix) match no element on the page.

EasyList exempts `://127.0.0.1` and `://localhost:` from generic element
hiding, so a check at the local `APP_URL` understates what a blocker hides on
the study domain. Load the page under another hostname: Chromium resolves
`*.localhost` names such as `bxc.localhost` to this machine, and the Vite dev
server accepts that origin. Filter lists change, so repeat the check on the
study domain before launch.

### Desktop playback

The respondent proof of concept was checked on macOS with Microsoft Edge
157.0.4341.60 using Vimeo HLS and production-built assets on an isolated local
database. Intake, a skipped first break, a completed second break, pause Creative
appearance/disappearance, fullscreen entry/exit, Continue, final-save network
failure/retry and the thank-you page's real stats request passed. The saved
database events and totals were read back.

Visible pause exposure stopped when the image was scrolled entirely out of the
viewport and resumed when it returned. A simulated `document.hidden` transition
also stopped exposure. Playwright kept both test tabs reporting visible, even
in a headed run, so an actual manual tab-switch check remains outstanding;
do not treat that simulated signal as verification of browser tab behavior.
The minimal pages were inspected at desktop and laptop sizes. This is not a
completed browser/OS matrix or approval of final participant controls.

Start with a visible player, standard controls, metadata preloading, and
user-initiated playback. Handle rejected playback promises; autoplay with sound
is not guaranteed.

Exercise native Safari HLS and the streaming implementation used elsewhere.
Progressive H.264/AAC MP4 may be a compatibility option, but inspect actual
codecs: the MP4 container alone proves nothing.

### HLS streaming engine

Outside Safari and iOS, the shared player streams HLS through Video.js HTTP
Streaming (VHS), not the browser's native HLS
([DEC-20261118T224331Z-quartz-dome](decisions/DEC-20261118T224331Z-quartz-dome.md)).
Chromium now reports native HLS support, and native playback stalled on
Vimeo streams. The app relies on these
[VHS options](https://github.com/videojs/http-streaming#options), set in
`resources/js/nuevo-player.js`:

- `html5.vhs.overrideNative: true`, with `nativeAudioTracks` and
  `nativeVideoTracks` set to `false`. This makes VHS handle HLS even when
  the browser claims native support.
- `html5.vhs.useNetworkInformationApi: false`. VHS chooses renditions from its
  own segment throughput measurements, not from the browser's coarse
  `navigator.connection.downlink` estimate, which held quality at 360p.

The `<source>` elements are moved into Video.js's `sources` option before
initialization. If they stay, Video.js keeps the browser's in-progress native
load and never consults VHS. Safari and iOS keep native HLS. The player
templates omit native controls so viewers cannot start playback before the
shared player initializes and registers the schedule. Playback requires JavaScript.

Progressive MP4 seeks repeat Vimeo's uncached `progressive_redirect`, and
some took more than 20 s in testing. Keep MP4 as a development-tool fallback,
not the default.

If automatic fallback is required, design and test it explicitly. Providing
both HLS and MP4 does not establish recovery from runtime network or decoding
failures.

## Delivery and diagnostics

- Use HTTPS and correct MIME types.
- Verify CORS for manifests, segments, captions, and progressive media as needed.
- Exercise byte-range requests, seeking, and delivery after redirects.
- Scope CSP to actual media/network origins and required `blob:` media/worker
  behavior. Do not inherit Google/Cast exceptions.
- Use browser network inspection to distinguish expiration, CORS, CSP, and
  decoding failures.
- Do not log bearer tokens or unnecessarily expose signed playback URLs.

## Creative breaks and test cells

The data model is recorded in
[decision 0001](decisions/0001-creative-pod-and-test-cell-model.md). Creative
break positions are marked on `/dev/creative-breaks` and stored in
`020_creative_breaks.csv`. The Content picker shows the title and Content ID
(or the Vimeo ID if unmapped) so repeated titles can be told apart. The Content
catalog sorts by Content ID by default, with unmapped entries last.
Reusable Creative pods are built on
`/dev/creative-pods` and stored in `060_creative_pods.csv` and
`070_creative_pod_creatives.csv`
([DEC-20261117T214511Z-cork-doorway](decisions/DEC-20261117T214511Z-cork-doorway.md)).
A Creative pod lineup places pods in order at each break number on
`/dev/creative-pod-lineups`, stored in `080_creative_pod_lineups.csv` and
`090_creative_pod_lineup_pods.csv`. Each test cell sets its pause Creative and
its lineup, restored from `030_pause_creatives.csv` and `100_test_cells.csv`
([DEC-20261117T224401Z-pine-frame](decisions/DEC-20261117T224401Z-pine-frame.md)).
Playback plays the cell's lineup pods at each break in order.

Each part defines one thing. A Content defines *when* breaks happen. The test
cell's lineup defines *which pods* play at each break number. A pod defines
*which Creatives* play, in order. The break number is the only link between a
Content and a lineup, so one lineup fits every Content with the same number of
breaks.

```mermaid
erDiagram
    CONTENT ||--o{ CREATIVE_BREAK : "defines when (break 1..n)"
    TEST_CELL }o--|| PAUSE_CREATIVE : "shows when paused"
    TEST_CELL }o--|| CREATIVE_POD_LINEUP : "chooses"
    CREATIVE_POD_LINEUP ||--o{ LINEUP_PLACEMENT : "pods per break number"
    LINEUP_PLACEMENT }o--|| CREATIVE_POD : "plays, in order"
    CREATIVE_POD ||--|{ POD_CREATIVE : "Creatives, in order"
    POD_CREATIVE }o--|| CREATIVE : "is"
    CREATIVE_BREAK }o..o{ LINEUP_PLACEMENT : "matched by break number at playback"
```

A break number can hold more than one pod, played in order, or none, in which
case that break plays nothing. In the current study each break holds one pod and
every test cell uses the same lineup.

The break page steps one frame at the Content's `frame_rate`, which the catalog sync takes as the
highest `fps` in the video's `play.progressive` renditions (for the Big Buck
Bunny test asset, 60 at 720p and above and 30 below). It seeks to the middle
of the target frame, because browsers can resolve a seek to an exact frame
boundary to either neighbour. Retain the
study vocabulary, not the old scheduling or delivery mechanisms:

- **Content:** the primary video.
- **Creative:** a research video presented within the experience.
- **Creative break:** a marked time in a Content where Creative interrupts it.
- **Creative pod:** a reusable, ordered sequence of one or more Creatives.
- **Test cell:** a research condition influencing the experience.

Do not port the old schedule tables, survey contracts, stitched HLS, Cast
breaks, or source-switching controller. The app implements the accepted
Content-break and test-cell model in this repository's own schema. Stitched HLS
is not assumed necessary.

## Implementation sequence

1. Configure the approved Content and Creative API folder URIs.
2. Verify catalog discovery with `php artisan media:sync`.
3. Confirm Nuevo licensing and the playback/browser baseline.
4. Build a minimal standalone Nuevo scrub player for development.
5. Implement the accepted Creative break and test-cell model in this repository.
6. Validate the agreed browser/OS matrix.

The first milestone is one Vimeo-hosted video playing reliably through Nuevo,
independently of Creative breaks, test cells, surveys, and casting.

### Acceptance criteria

- The development scrub player supports start, pause, seek, volume, and
  fullscreen. It has no completion action or survey redirect; those behaviors
  belong to participant playback work.
- HLS and any intended MP4 fallback are exercised separately.
- Permission, processing, missing-source, expired-link, and playback errors
  produce actionable failures.
- The Vimeo API token never reaches the browser.
- No casting dependencies or old study configuration are introduced.
- Production-built assets work without Vite running.
- Focused automated tests cover API failures and stable catalog identity;
  real-browser checks establish media compatibility.

When recording browser results, keep browser, browser version, operating
system, source format, and each test result in separate fields rather than
combining values in one table column.

If the previous checkout is available and access is authorized, consult its
client, scanner, synchronization, initializer, asset loader, license endpoint,
and regression tests for detail, not wholesale copying.
