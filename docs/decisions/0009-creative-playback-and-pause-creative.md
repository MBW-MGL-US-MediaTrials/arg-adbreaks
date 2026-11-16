# 0009: Creative playback and the pause Creative

- Status: Accepted
- Date: 2026-11-16
- Decision owner: Study owner

## Context

The schedule preview (#33) is the first page to play a Content with its
Creative pods and pause Creative. It needed answers to these questions: how pods
play, whether a skip button exists, when the pause Creative appears, whether
the preview may scrub, and whether the pause prompt (#42) is built now. There
is no ad server. Creatives are plain Vimeo videos chosen by the test cell
([decision 0001](0001-creative-pod-and-test-cell-model.md)).

## Options considered

- **Nuevo vroll plugin:** plays video pods from a JavaScript list by swapping
  the player source, then restores the Content and seeks back. It ships in the
  licensed archive. It uses ad-named labels and classes, which must be
  relabelled.
- **VAST-PRO:** needs VAST tags from an ad server. Not used
  ([decision 0007](0007-nuevo-vendor-files-and-license.md)).
- **Our own source switching:** full control, but repeats work vroll already
  does.
- **Nuevo banner plugin for the pause Creative:** shows its image as soon as
  the player pauses and requires a click-through link.
- **Our own pause overlay:** waits for a configurable delay and shows a
  countdown first.

## Decision

- Creative pods play through vroll. Each pod's Creatives share the pod's
  offset, so they play back to back. Items have no `href` or `title`, so the
  Creative is not clickable and shows no link banner.
- The skip button is an option. On the preview it is on by default and becomes
  active after 1 second.
- The pause Creative is the application's own overlay. It appears after the
  Content has stayed paused for a set delay, never during a Creative, and a
  countdown shows the time until it appears. Playing or seeking hides it.
- The development preview allows free scrubbing. Participant seeking is still
  open (#7).
- The pause prompt overlay (#42) waits for direction from the research team.
  (Amended 2026-11-16 by the owner: build a plain placeholder on the preview
  now to prove the mechanism. It is a text box on a solid background that
  appears once the Content reaches a set time, stays while the Content plays,
  hides while paused or during a Creative, and stops once the pause Creative
  has appeared. Its copy, look, timing and whether a test cell sets it still
  wait for the research team.)
- Ad-named vroll text is relabelled through Video.js language strings
  ("Creative", "Skip"). The vendor file stays unmodified.

## Consequences

- `resources/js/creative-schedule.js` holds the shared vroll and pause
  Creative logic for the preview and the participant player.
- vroll still adds `vjs-ad-playing` and `vast-*` classes to the player. The
  ad-blocker check in #22 must cover a page that loads `vroll.js`.
- The pause delay defaults to 3 seconds on the preview. The owner keeps 3
  seconds as the working value until the research team sets the study value.
- The pause prompt defaults to 10 seconds into the Content on the preview.
  The shared logic is in `resources/js/creative-schedule.js` so the
  participant player can reuse it.
- Creatives play their HLS source when one exists. VS Code's built-in browser
  (Electron) rejects H.264 High profile in MediaSource, so test playback in
  Edge, Chrome, or Safari.
