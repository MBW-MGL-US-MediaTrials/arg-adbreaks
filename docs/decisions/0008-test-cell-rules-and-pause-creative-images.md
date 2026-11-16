# 0008: Test cell rules and pause Creative images

- Status: Accepted
- Image-location and custom-serving provisions superseded by [decision 0010](0010-composed-pause-creative-and-vite-images.md); other provisions remain accepted.
- Date: 2026-11-13
- Decision owner: Study owner

## Context

[Decision 0001](0001-creative-pod-and-test-cell-model.md) separates Content pod
positions from test-cell Creative lineups and gives each test cell one static
pause Creative. Building the schema (#28), pause image upload (#29), and the
test cell editor (#30) needed answers to these questions: whether a pod
position may be empty, whether the pause Creative is optional, whether a
Creative may repeat, what a test cell key looks like, and where pause images
live so that [decision 0005](0005-reproducible-study-setup.md) holds.

## Options considered

- **Empty pod positions for control cells:** simpler control cells, but the
  total Creative load would differ between cells.
- **Every position filled, with filler Creative in control cells:** the
  Creative load stays the same in every cell.
- **Pause images kept out of git:** avoids brand images in the repository, but
  every server needs a manual upload and a fresh database loses the setup.
- **Pause images committed beside the seed CSVs:** `migrate:fresh --seed`
  restores them with the rest of the approved setup.

## Decision

- Every pod position in a test cell has at least one Creative. A control cell
  uses a Creative that is not the one under test, so the Creative load is
  the same in every cell.
- Every test cell has a pause Creative. A control cell uses a filler pause
  Creative from another brand.
- A Creative may appear more than once, within one pod or across pods.
- A test cell key is the value the survey sends: letters, digits, `-` and `_`,
  up to 32 characters, unique regardless of case.
- Pause Creative images are committed in
  `database/seeders/data/pause-creatives/`, named after the pause Creative's
  key. The application serves them from that folder, so there is one copy
  and no public storage link is needed. A pause Creative key must not contain
  a word that ad blockers match on (for example `ad` or `ads`), because it
  becomes the file name and part of the image URL.
- Pause Creatives, test cells, and lineups are stored in
  `030_pause_creatives.csv`, `040_test_cells.csv`, and
  `050_test_cell_pod_creatives.csv`. The lineup file uses the Vimeo video ID
  for each Creative.

## Consequences

The test cell editor rejects a save that leaves a pod position empty or has no
pause Creative. A pause Creative that a test cell uses cannot be deleted.
Committed images grow the repository, so uploads are limited in size. If the
research team later wants empty control pods or no pause Creative, record a new
decision that supersedes this one.
