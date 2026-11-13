# 0005: Reproducible study setup

- Status: Accepted
- Date: 2026-11-13
- Decision owner: Study owner
- Source: Owner's direction in the development session

## Context

Catalog setup and Creative pod marking take engineering and review effort.
Database-only edits are lost when another developer pulls the code, a server
is provisioned, or a local database is rebuilt. The owner wants approved work
to travel with the repository and prefers testing a clean migrate-and-seed
state rather than relying on accumulated local database changes.

## Options considered

- Keep setup only in the database and copy database snapshots between machines.
- Commit deterministic seeders and setup data so migrations and seeding can
  recreate the approved configuration.

## Decision

Use version-controlled seeders and data files as the source of truth for
approved study setup. The database is the application's working copy, not the
only durable record.

- Preserve catalog provider identity and durable metadata, application display
  titles, Content Creative pod markers, and test-cell assignments and ordering.
- Reference assets by stable Vimeo identity and study entities by stable keys,
  not auto-increment IDs from one developer's database.
- Setup-tool changes must have a path into reviewable seed data. Updating the
  database alone is not a completed setup change. Applying the same validated
  data directly to the local database is acceptable; invoking the seeder after
  every edit is not mandatory.
- Review the generated diff, commit approved configuration, and share it through
  the normal Git workflow. Saving in a tool does not authorize an automatic
  commit or push, nor does it mean the setup has been approved.
- Restoring the committed configuration must not depend on Vimeo, and must be
  repeatable without duplicating entities or losing approved relationships.
  Include setup seeders in the normal `DatabaseSeeder` path as they are built.
- Keep secrets, signed/expiring playback URLs, participant records, telemetry,
  and sync-job history out of committed setup. The seed run refreshes playback
  links after restoring setup ([decision 0006](0006-ordered-csv-seeds-and-playback-refresh.md)).

## Consequences

Validate setup changes using `php artisan migrate:fresh --seed` on a disposable
database, followed by checks that the saved catalog, markers, and assignments
were restored. Do not treat successful migration alone as proof that the
configuration survived.

The fresh command drops all tables. Confirm the target database is disposable
and obtain explicit approval before resetting the owner's database; never use
it on a shared or live study database. Normal provisioning and deployment use
`php artisan migrate --seed` with environment-supplied credentials.

The current `MediaAssetSeeder` calls the live Vimeo importer; it is not an
offline snapshot of approved setup. The catalog work in #18 must add the
durable seed-data workflow while retaining one implementation of Vimeo
discovery and synchronization. Pod and test-cell tooling must follow the same
rule. The exact UI mechanism for writing or exporting seed data still needs
agreement before implementation. Decision 0006 refines the format and the
playback-link refresh.
