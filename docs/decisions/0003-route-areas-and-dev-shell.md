# 0003: Route areas and the shared development shell

- Status: Proposed
- Date: 2026-11-13
- Decision owner: Jonathan Jusczyk

## Context

The application serves three audiences with different needs:

- The development team prepares the study: browsing Content and Creative,
  scrubbing Content to mark Creative pods, building test cells, and previewing
  a participant's experience. They work on laptops.
- The team also needs to watch the study while it runs ("mission control"),
  which is a separate page with a different usage pattern.
- Participants arrive from the Decipher survey on a phone or a laptop. They
  should see only what the study requires.

In the earlier `va_nr_26` project, development pages had inconsistent
navigation, routes were hard to discover, and several pages carried their own
copy of the video player. Those copies drifted apart.

## Options considered

- **One area with per-page access checks:** fewer route groups, but setup
  tools, monitoring, and participant pages mix, and each page must remember its
  own access rule.
- **Three route areas with one shell per area:** each area has its own prefix,
  access rule, and layout. Pages in an area share navigation and code.

## Decision

Use three route areas:

| Area | Prefix | Audience | Access |
|---|---|---|---|
| Setup tools | `/dev` | Development team, laptops | HTTP basic auth against the users table |
| Monitoring | `/admin` | Development team while the study runs | To be decided with the monitoring epic |
| Participant | Decided with the survey contract (#4) | Survey panelists, phones and laptops | Survey handoff |

Every `/dev` page renders inside the shared `<x-dev.layout>` component and is
registered in `config/dev.php`. The registry is the only source for the
navigation bar and the `/dev` overview, so every tool is listed in one place.
Each development-team member gets their own sign-in through
`php artisan dev:user {email}`.

Each capability, such as the video player, the Vimeo client, and Creative pod
scheduling, has one implementation that pages configure through options.

## Consequences

- `DevNavigationTest` fails when a `/dev` page is not registered, or when the
  registry names a route that does not exist.
- Participant pages never offer scrubbing or show study configuration.
- Basic auth has no sign-in throttling yet. The team shares an office IP
  address, so a per-IP limit would lock out everyone at once; a per-account
  limit is follow-up work.
- The `/admin` area's access model and layout are decided with its own epic.
