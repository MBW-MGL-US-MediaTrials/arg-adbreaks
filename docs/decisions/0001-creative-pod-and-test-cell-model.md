# 0001: Creative pod and test cell model

- Status: Accepted
- Date: 2026-11-13
- Decision owner: Study owner

## Context

The development team needs to mark where Creative interrupts each Content item
and configure which Creatives play at those positions. Assignment to a test cell
is made by the survey; the application stores the supplied assignment and
resolves the corresponding playback schedule.

## Options considered

- **Store positions and Creative assignments together:** couples study
  configuration to the media timeline and makes the same Content positions
  harder to reuse across test cells.
- **Keep Content positions separate from test-cell schedules:** lets the
  Content timeline remain stable while each test cell supplies the Creative
  sequence for each position.

## Decision

- Content owns its Creative pod positions. Each pod is one timestamp, marked
  within the planned dead air.
- Every Content item in the study has the same number of pods.
- A Creative pod owns the ordered sequence of one or more Creatives played at
  that position.
- A test cell defines the playback sequence across the Content's pod positions
  and supplies one pause Creative, which is a static image.
- The survey selects the test cell. The application does not assign
  participants or make study decisions.
- Store each value in its own column and represent ordered Creative sequences
  as related rows, not as a multi-value column.

## Consequences

Content pod positions can be marked and reviewed independently of test-cell
Creative lineups. Schema and schedule work must preserve pod order and Creative
order, validate that each Content has the study's required pod count, and
resolve the pause Creative from the survey-selected test cell. The exact schema
is implemented in the follow-up media and schedule issues.
