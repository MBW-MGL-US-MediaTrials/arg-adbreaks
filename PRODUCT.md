# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Survey participants** are redirected from an external survey engine into
  the app, watch an assigned portion of a show, and return to the survey.
- **The development team** uses internal tools to set up and operate the study.
  These tools have not been built yet.

## Product Purpose

The app sits between survey-engine steps. It plays a portion of a show for a
participant. When a completion trigger fires, it sends the participant back to
the survey engine.

Success means the participant gets through playback and back to the survey
reliably, with no confusion or dead ends.

## Operating Context

- Participants arrive by redirect from the survey engine and leave by redirect
  back to it.
- Media is hosted on Vimeo and played with Video.js and the Nuevo plugin. See
  [docs/vimeo-nuevo-handoff.md](docs/vimeo-nuevo-handoff.md).
- Participant playback targets broad player-supported coverage on macOS,
  Windows, iPhone/iOS, and Android, with representative integration checks
  rather than an exhaustive matrix. See
  [decision 0004](docs/decisions/0004-participant-platform-coverage.md).
- Development and administration tools are laptop-only; casting is out of scope.

## Capabilities and Constraints

- Participant data that can identify a person, such as an IP address, must
  never be committed to the repository and must stay in ignored storage.
- The proof of concept's completion trigger is a configurable duration of
  Content playback, defaulting to five seconds. The respondent then returns
  to the survey with its `state` value, by Continue or automatically, depending
  on `SURVEY_AUTO_REDIRECT`
  ([DEC-20261118T142919Z-basalt-walkway](docs/decisions/DEC-20261118T142919Z-basalt-walkway.md)).
  The final completion trigger, and which return mode the study uses, remain
  open.
- Open decision: the scope of the development team's tools.

## Product Principles

1. The participant's path is short and unambiguous: arrive, watch, return.
2. Design stays minimal. The content and the task lead, not the interface.
3. All development-team tools share one consistent look and feel.
4. Protect participant privacy by default.
