# DEC-20261118T142919Z-basalt-walkway: Survey round trip and one name per person

- Status: Proposed
- Date: 2026-11-18
- Decision owner: Study owner

## Context

An engineer tested the trip from the survey to the media experience and back
from the live survey for the first time. The survey sent the browser to
`/respondent/<id>/watch?state=…`, but the app had no such entry. It only had
`/respondent/<ULID>/watch`, keyed by an experience ULID that the survey never
sees, and a mock thank-you page with no way back to the survey.

The VideoAmp study app (`va_nr_26`) already ran this round trip successfully.
The owner wants that flow repeated here: the survey stores the assignment
through the API, sends the browser to the app with only the person's ID and a
survey `state` value, and the app sends the browser back with that `state` so
the survey continues where it stopped. Netflix's pause Creative stats API comes
on top of this flow and does not change it.

The person's identifier had also been called `id`, `uuid`, `survey_id`,
`participant_id` and `respondent_id` in different places.

## Options considered

- **Keep the experience ULID in the link:** the survey must read the intake
  response and build a different URL per run. Decipher's redirect cannot easily
  do this, and VideoAmp did not need it.
- **Repeat VideoAmp's flow (chosen):** the link carries the person's ID and the
  survey state. The app looks up what the survey already stored. VideoAmp's
  code is used as a guide; its casting, guided setup and survey-specific
  testing shortcuts are not brought over.

## Decision

- One person is a **respondent**, identified everywhere by `respondent_id`.
  This includes the intake field, the stats lookup and the database column.
  The only exception is the entry link, which keeps VideoAmp's `uuid` query
  name because survey links already use it.
- One run is an **experience**, identified by `experience_id` (a ULID). A
  respondent may have any number of experiences. Whether a person may have more
  than one, and which test cell and Content they see, is the survey's business;
  the app does what it is told and reports back.
- The flow is:
  1. The survey sends `POST /api/v1/media-experiences` with
     `{respondent_id, list?, test_cell, content_id}`. The response is
     `201 {experience_id}`.
  2. The survey sends the browser to
     `{APP_URL}/experience?uuid={respondent_id}&state={state}`.
  3. The app finds that respondent's newest experience that has not returned to
     the survey, stores `state` encrypted on it, starts a fresh session holding
     only the experience ID, and redirects to a clean `/experience` URL.
  4. After the completion trigger, the experience returns to the survey as in
     VideoAmp. With `SURVEY_AUTO_REDIRECT=false` (the default, as in VideoAmp)
     Continue appears; with `true` the page saves final playback data and
     submits the same protected form itself. Either way it posts to
     `/experience/return`, the app marks the experience as returned, once, and
     sends the browser with a `303` to `SURVEY_RETURN_URL` with `state`
     appended. A second return is refused, so the survey cannot be resumed
     twice from the same experience.
- `SURVEY_RETURN_URL` must be HTTPS. Production refuses to return without it.
  Outside production, a missing value returns to `/dev/api-testing`, which acts
  as the survey for local testing.

## Consequences

- This supersedes the `id`/`survey_id` naming, the `experience` and `watch_url`
  response fields and the mock thank-you page from
  [decision 0010](0010-media-experience-proof-of-concept.md).
- The survey programmer must agree to the new intake field and entry link. The
  Decipher contract is still open in issue #4.
- `SURVEY_RETURN_URL` must be set for each deployed survey.
- Still open: the final completion trigger, and which return mode the live
  study uses. Switching mode is a configuration change, not a code change.
  VideoAmp's testing-only early return is not repeated.
- Verified by the feature tests in `tests/Feature/MediaExperienceTest.php` and
  the dev tool tests in `tests/respondent-tool.test.mjs`.
