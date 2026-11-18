# 0010: Composed pause Creative and Vite images

- Status: Accepted
- Date: 2026-11-16
- Decision owner: Study owner
- Thumbnail-ownership provision superseded by [decision 0011](0011-content-thumbnail-candidates.md); other provisions remain accepted.
- Source: Issue #55, the owner's implementation-proposal approval, and the owner's
  approval of the study deck's examples as the visual target (same day)

## Context

[Issue #55](https://github.com/MBW-MGL-US-MediaTrials/Netflix-BrandXContent-2026-Laravel/issues/55)
defines the reference measurements and separates the test cell's pause Creative
from the Content's thumbnail and catalog title. The owner approved the following
answers and clarified that development-tool uploads are committed source assets
processed by Vite, not runtime public-disk uploads. The shared record-ID generator
is unavailable; the owner explicitly approved numbered records for this task.

## Options considered

- Pre-render an image for every Content/test-cell pairing, or compose live.
- Include pods in remaining time, or use the Content timeline alone.
- Omit a missing thumbnail, or report incomplete setup and block playback.
- Share one image registry, or keep thumbnails directly on Content.
- Serve images from the seed folder or Laravel public storage, or build committed
  resource images through Vite.

## Decision

- Compose a 16:9 frame live in HTML/CSS. Use one reusable component and shared
  playback logic for `/dev/preview` and the eventual participant page. There is
  no participant page in this branch yet; do not invent its survey flow here.
- The visual target is the eight composed examples in the study deck
  ("Creative Fusion: Ads Measurement Study"), committed as web-sized references
  in [`docs/reference/pause-creative/`](../reference/pause-creative/) and named
  by pause Creative key. Match their geometry.
- Show 6:5 artwork at full height against the right edge, with a solid fill
  chosen per pause Creative. The artwork's left edge fades into the fill over the
  first 20% of the artwork's width (about 13.5% of the frame), matching the deck.
- Require 6:5 backgrounds rather than silently crop other ratios; the upload
  rejects other ratios. Resolution may vary.
- Replace the placeholder posters with the eight approved L'Oréal Paris and Ulta
  Beauty pause Creatives. Their fill colours are sampled from the deck examples.
  Test cell `test1` uses `loreal-bridgerton`. The old posters were Content
  thumbnails; one (`thewitcher.jpg`) stays as the placeholder thumbnail of the
  only catalog Content until re-sourced artwork replaces it.
- Place the Content box as the deck does: 3.2% from the left and 9.3% from the
  top of the frame, 28.6% wide and 81.4% tall (about 0.62:1), with a thin white
  border and rounded corners. The 2:3 portrait thumbnail fills it with
  `object-fit: cover`, which crops a little from each side. Recommend 2:3
  thumbnails of at least 1200 × 1800 px.
- Show the Content's catalog `title` exactly as entered. No episode fields or
  title parsing. The play button and red/grey progress bar sit at the box bottom.
- Remaining minutes are `ceil(max(0, duration - position) / 60)`, with singular
  wording for one minute and zero at completion. Both time and the read-only
  progress bar use Content duration and Content position, excluding pods. Never
  read a Creative's source-switched duration as Content duration.
- The accessible play button resumes Content just like unpausing and surfaces
  playback errors. Preserve the existing pause delay and hide-on-resume/seek
  behaviour, and never show the composition during a Creative.
- Allow incomplete catalog authoring, but block preview/participant playback
  for Content without a thumbnail with an actionable setup error. Do not block
  the test cell or silently substitute another layout.
- A thumbnail belongs directly to Content, not a shared image registry. Add
  `thumbnail_file` to `MediaAsset` and `010_media_assets.csv`, keyed by stable
  Vimeo ID. Add `fill_color` to `PauseCreative` and `030_pause_creatives.csv`.
  Preserve the existing numeric seed ordering and offline repeatable restore.
- Tag/enforce image roles through typed upload boundaries, separate directories
  and role-filtered pickers; never offer a Content thumbnail as a background.
- Store committed source images under
  `resources/images/content-thumbnails/{vimeo-id}.{ext}` and
  `resources/images/pause-creatives/{creative-key}.{ext}`. Move existing
  backgrounds rather than maintain two copies. This supersedes only decision
  0008's image-location and custom-serving provisions.
- Register both image trees through the Laravel Vite plugin's `assets` option.
  Resolve image URLs with `Vite::asset(...)`, including URLs in player config.
  No public-disk URLs, storage symlink, or custom image-serving controller.
- Upload saves preserve the database, CSV and source images together, including
  rollback and read-back verification. A setup save never commits automatically.
- Build images with `npm run build` for production; source additions and
  replacements require a rebuild. A development Vite server serves source
  assets during authoring. Uploads do not launch builds automatically.
- All `/dev` requests return 404 in production using Laravel's resolved
  application environment. Enforce this at request time, including cached
  routes. Non-production tools remain local-only; this is not authentication
  for a publicly exposed staging environment.
- Rename the dev navigation, overview and page heading to "Content catalog".
  The test cell still chooses only the pause Creative; any Content pairing is
  allowed. The pause prompt (#42) remains out of scope.

## Consequences

The composition is `<x-pause-creative-frame>` with its styles in
`resources/css/app.css` and its behaviour in `resources/js/creative-schedule.js`.
Geometry is in percentages of the 16:9 frame and type scales with container
query units. While it shows, the player's control bar and big play button are
hidden. The Nuevo skin forces a transparent background on every player button
(`!important`), so the play button's white circle is drawn in its SVG; the frame
styles are unlayered so the skin's element resets cannot override them.

Validate upload roles, rollback, exact seed restoration, production route
blocking (including cached routes), Vite manifest URLs, new-file/replacement
preview behaviour and shared playback behaviour. Test playback in a compatible
browser, not VS Code's built-in browser. Final visual acceptance is the owner's,
against the references in `docs/reference/pause-creative/`.

The seed-data carry-over was published separately as commit `1ce8b71`.

Implemented on the #55 branch: Content thumbnail upload, replacement and
removal on the Content catalog page; pause Creative fill colours and 6:5 upload
validation; the eight approved pause Creatives and the placeholder thumbnail in
seed data; and the composed frame in `/dev/preview`. Not yet done: the
participant page (it does not exist yet) and the owner's visual acceptance
against the deck references.
