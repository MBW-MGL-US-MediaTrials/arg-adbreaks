# DEC-20261118T155415Z-glass-pavilion: Name survey API parameters and results

- Status: Proposed
- Date: 2026-11-18
- Decision owner: Jonathan Jusczyk

## Context

The survey assigns a respondent to Content and a test cell, then reads tracked
outcomes after playback. The previous API exposed the internal run ULID and
used `test_cell` for a lookup value without naming it as an ID.

## Options considered

- **Expose the run ULID:** Lets the survey pin a run, but makes it responsible for
  an identifier it does not need.
- **Look up results by respondent ID:** Keeps run selection internal while
  supporting multiple runs per respondent.

## Decision

Use **Store Media Experience Parameters** (`POST /api/v1/store-media-experience-parameters`)
and **Get Media Experience Results** (`GET /api/v1/get-media-experience-results`).
The store request uses `content_id` and `test_cell_id` as stable study strings,
not local numeric primary keys. It acknowledges the submitted `respondent_id`.
The results request uses only `respondent_id`; Laravel selects the latest
stored run by internal ULID and returns its tracked outcomes.

## Consequences

This updates the API contract in
[the survey round-trip decision](DEC-20261118T142919Z-basalt-walkway.md) without
changing browser entry or return. The testing page shows the current approved
Content IDs and configured Test Cell IDs. Update the study setup when the final
allowed strings are supplied.
