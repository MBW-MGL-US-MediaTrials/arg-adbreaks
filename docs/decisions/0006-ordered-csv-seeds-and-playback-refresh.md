# 0006: Ordered CSV seeds and playback refresh

- Status: Accepted
- Date: 2026-11-13
- Decision owner: Study owner
- Source: Owner's clarification in the development session

## Context

[Decision 0005](0005-reproducible-study-setup.md) requires reproducible,
version-controlled setup. The owner clarified the preferred format: CSV files
in the seeders directory, with filenames determining dependency order. The
owner considered committing expiring Vimeo links, then preferred committing
stable Vimeo locations and having the migrate-and-seed command refresh the
temporary playback links, so a new machine is ready to play without a separate
manual Vimeo step.

## Options considered

- Commit signed playback URLs with expiry metadata alongside stable setup.
- Commit ordered CSV setup with stable Vimeo identity, and refresh expiring
  playback links as part of `php artisan migrate --seed`.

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
- `php artisan migrate --seed` (and `migrate:fresh --seed`) provisions the
  whole application: schema migrations run, `DatabaseSeeder` restores the CSV
  setup, and then the seed run refreshes playback links for the seeded Vimeo
  assets. Schema migration files themselves never call Vimeo; the refresh is
  the final step of the seed phase of the same command.
- The refresh only renews playback links for assets already in the seed data.
  Discovering new videos in the Vimeo folders remains the catalog sync's job.
- Record each playback link's expiry, and run a scheduled refresh that renews
  links before they expire.

## Consequences

On a new machine, configure the Vimeo token and run:

```sh
php artisan migrate --seed
```

The approved setup is restored from the CSV files first, so it never depends on
Vimeo. The refresh step then makes the seeded assets playable. If no Vimeo
token is configured (for example, in automated tests), the refresh is skipped
with a visible warning. If a token is configured and Vimeo fails, the command
reports the failure instead of succeeding silently; the restored setup stays
in place and the refresh can be retried.

Implemented: the ordered CSV import and save for the catalog
(`010_media_assets.csv`, with validation that reports file and line), covered by
tests for clean restoration, repeat seeding, and malformed rows.

Not implemented yet: the refresh step inside seeding and the scheduled
expiry-aware refresh. Until then, run a catalog sync (the `/dev/catalog` button
or `php artisan media:sync`) after seeding to create playback links. Tests must
cover the refresh step with faked Vimeo responses and refresh failure.
