# 0004: Participant platform coverage

- Status: Accepted
- Date: 2026-11-13
- Decision owner: Study owner
- Source: [Owner response on #9](https://github.com/MBW-MGL-US-MediaTrials/Netflix-BrandXContent-2026-Laravel/issues/9#issuecomment-6862180074)

## Context

Participants can arrive on a phone or laptop. The owner can test on Mac,
Windows PC, iPhone, and Android, and prefers broad player-supported coverage
over an exhaustive device/browser matrix.

## Options considered

- Require an exhaustive browser, operating system, and device cross-product.
- Target the devices supported by the selected player and media formats, with
  representative checks of this application's integration.

## Decision

- Support participant playback broadly on macOS, Windows, iPhone/iOS, and
  Android where Video.js, Nuevo, and the configured media formats support it.
- Use representative hands-on checks on those platform families rather than
  claiming every possible combination has been tested.
- Record each actual browser, version, operating system, source format, and
  test result in a separate field during launch QA.
- Keep casting out of scope. The `/dev` and `/admin` tools remain laptop-only.

## Consequences

Participant interfaces must accommodate mobile as well as laptop use.
Documented player support guides implementation but does not prove that our
integration works on a device. Launch QA records the tested combinations and
any known limitations; it must not imply universal compatibility.
