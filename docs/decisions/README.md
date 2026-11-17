# Decision records

Record significant technical or product decisions here, so later contributors
can see what was chosen, why, and what was rejected. Examples include the Vimeo
access model, player licensing, and Creative pod and test-cell design.

## Adding a record

1. Copy [0000-template.md](0000-template.md) to the next number, for example
   `0001-vimeo-access-model.md`.
2. Fill in each section and set the status to `Proposed`.
3. Open a pull request. Set the status to `Accepted` when the decision owner
   approves it.
4. Add a row to the index below.

Do not rewrite an accepted record. When a decision changes, add a new record and
set the old record's status to `Superseded`, linking to the replacement.

## Index

| Number | Title | Status | Date |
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

Two parallel branches independently recorded `0010`. Both historical records
and their file names are preserved; use the full title or file link to distinguish
them until the record-ID workflow is clarified in
[#56](https://github.com/MBW-MGL-US-MediaTrials/Netflix-BrandXContent-2026-Laravel/issues/56).
