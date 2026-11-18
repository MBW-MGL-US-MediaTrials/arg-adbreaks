# 0010: Survey APIs and the respondent playback proof of concept

- Status: Accepted; the naming, intake response and mock thank-you page are superseded by [DEC-20261118T142919Z-basalt-walkway](DEC-20261118T142919Z-basalt-walkway.md)
- Date: 2026-11-16
- Decision owner: Study owner

## Context

The survey assigns a respondent ID, optional panel list, test cell and Content.
Laravel must honor that assignment, not randomize or make allocation decisions.
The existing shared schedule player already supports Creative pods and a pause
Creative. Participant controls and the final completion trigger remain open.

## Options considered

- **Reuse one experience per survey ID:** simpler lookup, but repeated developer
  tests would overwrite or mix playback history.
- **Create a ULID experience per submission:** preserves each run independently.
  ID-based statistics select the newest ULID.
- **Finalize study controls now:** premature while research requirements are
  unresolved.
- **Use provisional controls and completion:** proves the integration without
  asserting a final study contract.

## Decision

- Every valid survey submission creates a fresh ULID experience. The survey ID
  is globally scoped; `list` is optional metadata, not part of its identity.
  Repeated submissions never overwrite an older experience.
- Assignment uses the test-cell key and Content's Vimeo video ID. Store those
  stable identifiers, not local setup row IDs, because setup reseeding recreates
  test-cell rows.
- The two survey endpoints are unauthenticated for this proof of concept at the
  owner's request. Calls hidden inside the survey are not access control.
- Participant playback is being verified on desktop/laptop browsers for this
  milestone. This does not resolve or supersede the broader platform coverage
  in decision 0004.
- Reuse the shared player with basic controls, seeking/fullscreen, skipping
  after one second, a three-second pause delay and the placeholder pause prompt
  at ten seconds. These are development settings, not final study controls.
- Continue becomes available after five seconds of actual Content playback,
  excluding pauses, stalls, seeking and video Creatives. This temporary constant
  is shared with the visible countdown on `/dev/preview`; it is not a test-cell
  setting yet. Only clicking Continue completes and redirects.
- Return exactly `pause_creative_appeared` and
  `pause_creative_visible_seconds`. The latter sums visible pause Creative
  exposure across appearances, excluding hidden-document and fully offscreen
  time. Appearance and exposure are distinct.
- The mock thank-you page requests the real statistics endpoint using the
  experience ULID, so another run with the same survey ID cannot change that
  page's result.

## Consequences

- Raw playback/Creative/visibility events and cumulative counters are runtime
  database data, never committed seed data. No IP address or user agent is
  collected by this feature.
- Event batches are ordered and retryable. Only the most recently opened watch
  page for an experience can write; reloading preserves acknowledged totals.
  Continue waits for the final batch to be acknowledged before redirecting.
- Browser geometry, document visibility and focus do not prove human attention
  or detect every overlapping window. Client-reported metrics are not
  fraud-resistant. A browser crash or forced termination can lose unacknowledged
  events; background lifecycle delivery is best effort.
- Stable assignment keys resolve current setup at watch-page load. This is not
  immutable schedule versioning; deleting assigned setup makes the experience
  unavailable until it is restored.
- API access control, final controls, per-cell Continue requirements, final
  completion/return-survey behavior, browser matrix and production privacy/
  retention safeguards remain deployment work.
- The owner approved this repository's numbered record convention while the
  shared record-ID tooling discrepancy is investigated in #56. Historical
  records are not renamed.
