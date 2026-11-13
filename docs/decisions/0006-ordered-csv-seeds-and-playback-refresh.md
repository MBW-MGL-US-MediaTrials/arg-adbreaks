# 0006: Ordered CSV seeds and playback refresh

- Status: Accepted
- Date: 2026-11-13
- Decision owner: Study owner
- Source: Owner's clarification in the development session

## Context

[Decision 0005](0005-reproducible-study-setup.md) requires reproducible,
version-controlled setup. The owner clarified the preferred format: CSV files
in the seeders directory, with filenames determining dependency order. The
owner considered committing expiring Vimeo links, then preferred preserving
stable Vimeo locations while fetching temporary playback access separately.

## Options considered

- Commit signed playback URLs with expiry metadata alongside stable setup.
- Commit ordered CSV setup with stable Vimeo identity, and manage expiring
  playback access separately in the runtime database.

## Decision

Use the second option, building on decision 0005:

- Keep durable setup in CSV files under `database/seeders/`, using numeric
  filename prefixes to define dependency order. For example, asset rows must
  be restored before pod markers or test-cell assignments that reference them.
- Use a fixed, validated CSV schema for each dataset. Seeders must report
  malformed rows or missing dependencies rather than silently skip them.
- Setup saves must preserve the CSV representation as well as apply the
  validated change to the working database. Do not generate PHP source from
  arbitrary form inputs or automatically commit or push generated data.
- Seed stable Vimeo video IDs, API paths, and folder identity along with
  durable catalog metadata and application-owned configuration. These are
  provider locations, not temporary media delivery links.
- Do not commit signed playback URLs, API tokens, or other credentials.
  Store temporary playback sources and their known expiry/refresh state in the
  runtime database. Use provider expiry information where available; do not
  invent a guaranteed lifetime when the provider does not supply one.
- Refresh missing or expiring playback sources after seeding, and provide
  scheduled expiry-aware refresh. Keep that operation separate from schema
  migrations so a Vimeo outage cannot prevent database structure/setup
  restoration.

## Consequences

Fresh migrate-and-seed restores approved study setup without an external API.
Playback on a new machine still requires Vimeo access to acquire current
delivery links; stable Vimeo identity alone is not a playable source.
Environment-supplied credentials are required for that separate operation.

The current commands can be invoked in sequence:

```sh
php artisan migrate --seed
php artisan media:sync
```

Currently `media:sync` refreshes the full catalog, not only expired sources.
Ordered CSV import/save and expiry-aware scheduling remain implementation work
for catalog and playback tooling. The eventual provisioning workflow should
make the separate refresh step convenient without hiding failures or running
network requests inside migrations. Tests must cover clean CSV restoration,
repeat seeding, and playback-source refresh failure independently.
