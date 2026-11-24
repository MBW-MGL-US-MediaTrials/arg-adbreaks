# Decision records

Record significant technical or product decisions here, so later contributors
can see what was chosen, why, and what was rejected. Examples include the Vimeo
access model, player licensing, and Creative pod and test-cell design.

## Adding a record

1. Generate the record ID from the UTC time the decision was made. Use the
   actual time; never invent one:

   ```sh
   php artisan record:id DEC --at=20261118T150000Z
   ```

   The command prints the ID and saves nothing. If another decision already
   uses that second, it fails and asks for the actual recorded milliseconds
   (`--at=20261118T150000.123Z`). If those are not known, stop and ask.
2. Copy [0000-template.md](0000-template.md) to `<ID>.md`, using the printed
   ID. Fill in each section and set the status to `Proposed`. Check the ID with
   `php artisan record:check-id <ID> --kind=DEC`.
3. Open a pull request. Set the status to `Accepted` when the decision owner
   approves it.
4. Add a row to the index below.

Do not rewrite an accepted record. When a decision changes, add a new record and
set the old record's status to `Superseded`, linking to the replacement.

## Index

| Record | Title | Status | Date |
|---|---|---|---|
| [0001](0001-creative-pod-and-test-cell-model.md) | Creative pod and test cell model | Accepted | 2026-11-13 |
| [0003](0003-route-areas-and-dev-shell.md) | Route areas and the shared development shell | Proposed | 2026-11-13 |
| [0004](0004-participant-platform-coverage.md) | Participant platform coverage | Accepted | 2026-11-13 |
| [0005](0005-reproducible-study-setup.md) | Reproducible study setup | Accepted | 2026-11-13 |
| [0006](0006-ordered-csv-seeds-and-playback-refresh.md) | Ordered CSV seeds and playback refresh | Accepted | 2026-11-13 |
| [0007](0007-nuevo-vendor-files-and-license.md) | Nuevo vendor files and license | Accepted | 2026-11-13 |
| [0008](0008-test-cell-rules-and-pause-creative-images.md) | Test cell rules and pause Creative images | Accepted | 2026-11-13 |
| [0009](0009-creative-playback-and-pause-creative.md) | Creative playback and the pause Creative | Accepted | 2026-11-16 |
| [0010](0010-composed-pause-creative-and-vite-images.md) | Composed pause Creative and Vite images | Accepted | 2026-11-16 |
| [0010](0010-media-experience-proof-of-concept.md) | Survey APIs and the respondent playback proof of concept | Accepted | 2026-11-16 |
| [0011](0011-content-thumbnail-candidates.md) | Content thumbnail candidates per approved Content | Accepted | 2026-11-17 |
| [0012](0012-approved-content-ids-in-survey-api.md) | Approved Content IDs in the survey API | Accepted | 2026-11-17 |
| [DEC-20261117T212837Z-clay-beam](DEC-20261117T212837Z-clay-beam.md) | Record IDs from an Artisan command | Proposed | 2026-11-17 |
| [DEC-20261117T214511Z-cork-doorway](DEC-20261117T214511Z-cork-doorway.md) | Creative breaks and reusable Creative pods | Proposed | 2026-11-17 |
| [DEC-20261117T224401Z-pine-frame](DEC-20261117T224401Z-pine-frame.md) | Test cells choose a Creative pod lineup | Proposed | 2026-11-17 |
| [DEC-20261118T142919Z-basalt-walkway](DEC-20261118T142919Z-basalt-walkway.md) | Survey round trip and one name per person | Proposed | 2026-11-18 |
| [DEC-20261118T151116Z-brass-ramp](DEC-20261118T151116Z-brass-ramp.md) | Study portal navigation and access | Proposed | 2026-11-18 |
| [DEC-20261118T155415Z-glass-pavilion](DEC-20261118T155415Z-glass-pavilion.md) | Name survey API parameters and results | Proposed | 2026-11-18 |
| [DEC-20261118T193700Z-pine-doorway](DEC-20261118T193700Z-pine-doorway.md) | Control and standard pause Creatives | Proposed | 2026-11-18 |
| [DEC-20261118T201044Z-basalt-pavilion](DEC-20261118T201044Z-basalt-pavilion.md) | Serve new study images before the next Vite build | Proposed | 2026-11-18 |
| [DEC-20261118T224331Z-quartz-dome](DEC-20261118T224331Z-quartz-dome.md) | Stream HLS through Video.js outside Apple browsers | Proposed | 2026-11-18 |
| [DEC-20261124T154610Z-iron-staircase](DEC-20261124T154610Z-iron-staircase.md) | Use Redis for sessions and cache | Accepted | 2026-11-24 |

Existing numbered records keep their filenames. Two
parallel branches independently recorded `0010`; use the full title or file link
to distinguish them. Use generated IDs for new records, as described in
[DEC-20261117T212837Z-clay-beam](DEC-20261117T212837Z-clay-beam.md).
