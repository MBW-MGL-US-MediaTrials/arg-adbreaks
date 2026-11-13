# Vimeo and Nuevo integration handoff

## Status and source

This document records an owner-supplied agent handoff from the earlier
`va_nr_26` application. The source agent reported inspecting its Vimeo client,
catalog scanner and synchronization, Nuevo initializer, asset loading, license
endpoint, CSP, and catalog tests. Those findings have not been independently
verified in this repository.

Carry forward integration knowledge, not the old application architecture.
This repository currently contains the Laravel scaffold and Boost setup; the
playback integration described below is not implemented.

## Proposed project baseline

- Direct Vimeo-hosted playback using Video.js with Nuevo, not Vimeo's iframe.
- Current desktop/laptop Chrome, Edge, Firefox, and Safari.
- No Chromecast, AirPlay, TV connection gates, casting SDKs, or receivers.
- Creative pods and test cells are expected, but their architecture must be
  discussed with the owner before implementation.
- Verify a browser/OS matrix; do not promise universal format compatibility.

This baseline comes from the supplied handoff. Confirm it with the owner before
implementation, including supported operating systems and browser versions.

## Vimeo API

### Server-side access

The source project used Laravel's HTTP client without a Vimeo PHP SDK:

- Base URL: `https://api.vimeo.com`.
- Bearer token from environment-backed `VIMEO_ACCESS_TOKEN` configuration.
- Accept header: `application/vnd.vimeo.*+json;version=3.4`.
- Five-second connection timeout and twenty-second request timeout.
- Bounded retries for GET connection failures and server errors.
- Explicit errors for missing credentials and unsuccessful requests.

These are reference settings. Verify current API requirements, account
entitlements, token scopes, and video privacy settings before using them.
`/oauth/verify` can report granted scopes. Start with read-only access; uploads
and video replacement are outside the initial milestone.

Keep the API bearer token out of HTML, JavaScript, source control, logs, and
client-visible errors. Playback URLs necessarily reach the browser; the API
token must not.

### Discovery and identity

The source catalog recursively traversed a configured Vimeo project folder:

1. Fetch root folder metadata.
2. Fetch `{folder_uri}/items` with `per_page=100`.
3. Recurse into `folder` items and collect `video` items.
4. Follow `paging.next` until exhausted.

Folder URIs have the shape `/users/{user_id}/projects/{project_id}`. Configure
this application's folder independently and request only necessary fields:
identity, name, duration, processing status, modification time, and renditions.
For a small library, explicit selected video IDs may be simpler; confirm the
catalog requirement before building administration screens.

Use the Vimeo video ID as stable provider identity, never a title, filename,
folder, slug, or delivery URL. Repeated imports should update rather than
duplicate assets.

Separate provider-owned metadata (name, processing status, duration,
renditions, URLs) from application-owned decisions (display title,
Content/Creative classification, approval, research configuration).
Synchronization must not overwrite those decisions.

Do not inherit old folder classification or missing-video policies. Complete
discovery successfully before concluding that existing assets disappeared.

### Sources and lifetime

The source scanner read `video.files`, identified HLS by `quality: hls`, and
selected the highest-height progressive rendition. It stored
`application/x-mpegURL` for HLS and `video/mp4` for progressive MP4.

Highest resolution is not necessarily the right default: evaluate startup
time, bandwidth, and adaptive streaming. Verify the exact HLS/MP4 fields,
access behavior, and URL lifetime selected for this application.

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
8.23.9. These are reference versions, not dependency pins. Verify the supplied
distribution's compatibility and streaming support.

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

The source license endpoint safely serialized JavaScript defining
`window.licenseKey`, set a JavaScript content type, disabled caching, and failed
on missing configuration. The browser-visible player license is distinct from
the secret Vimeo API token. Verify the supplied distribution's requirements.

### Desktop playback

Start with a visible player, standard controls, metadata preloading, and
user-initiated playback. Handle rejected playback promises; autoplay with sound
is not guaranteed.

Exercise native Safari HLS and the streaming implementation used elsewhere.
Progressive H.264/AAC MP4 may be a compatibility option, but inspect actual
codecs: the MP4 container alone proves nothing.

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

## Creative pods and test cells: design deferred

Retain vocabulary, not old scheduling or delivery mechanisms:

- **Content:** the primary video.
- **Creative:** a research video presented within the experience.
- **Creative pod:** an ordered group of Creatives at a presentation position.
- **Test cell:** a research condition influencing the experience.

Do not port schedule tables, lineup rules, survey contracts, stitched HLS, Cast
breaks, or the source-switching controller. Desktop-only playback removes the
receiver constraints behind those choices. Discuss the revised architecture
before selecting delivery mechanisms; stitched HLS is not assumed necessary.

## Implementation sequence

1. Confirm installed packages and the playback/browser baseline.
2. Confirm Vimeo access and Nuevo licensing.
3. Retrieve metadata and sources for one approved video.
4. Build a minimal standalone Nuevo browser player.
5. Validate the agreed browser/OS matrix.
6. Separately discuss and implement Creative pods and test cells.

The first milestone is one Vimeo-hosted video playing reliably through Nuevo,
independently of Creative pods, test cells, surveys, and casting.

### Acceptance criteria

- Start, pause, seek, volume, fullscreen, and completion work across the matrix.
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
