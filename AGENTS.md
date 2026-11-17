<laravel-boost-guidelines>
=== .ai/repository rules ===

# Repository Guidance

- Follow [CONTRIBUTING.md](CONTRIBUTING.md) for Git and GitHub operations.
- Before media integration work, read the [Vimeo and Nuevo handoff](docs/vimeo-nuevo-handoff.md). Treat source-project findings as reference knowledge, not verified APIs or implemented features.
- Confirm playback scope and discuss Creative break/test-cell design with the owner before implementation. Do not port casting architecture.
- Use "creative" in all code, routes, CSS classes, HTML attributes, file names, and database names. Never use "ad" or "ads", because ad blockers match on those words and can break playback. The owner may say "ad" in conversation; it means Creative. Where a third-party API requires an ad-named option (for example, a Nuevo setting), wrap it behind a creative-named boundary.
- The earlier `va_nr_26` application is reference knowledge, not a codebase to port. Reuse a component from it only when it is small, self-contained, free of casting, schedule, stitched-HLS, and old survey-contract coupling, and covered by tests here. Bring in one component per pull request, name the source file, and list what was removed or changed. Do not bring over code that would later need undoing.
- When the owner makes a significant technical or product decision, record it in [docs/decisions/](docs/decisions/README.md) using the template there.
- The shared ID tool for record IDs (`TYPE-YYYYMMDDTHHMMSSZ-adjective-noun`) is `php artisan record:id <REQ|DEC|RUN|REL|DOC> --at=<UTC event time>`; check an ID with `php artisan record:check-id <ID> --kind=<TYPE>` ([decision DEC-20261117T212837Z-clay-beam](docs/decisions/DEC-20261117T212837Z-clay-beam.md)). Pass the actual event time, never the current time by default. `record:id` searches `docs/` for same-type IDs from the same second; on a collision, use the event's actual recorded milliseconds or stop and ask. Do not edit the word lists in `App\Support\RecordIdentifier`. Numbered decision records up to `0010` keep their names.
- Never commit participant data that can identify a person (for example, IP addresses), including in fixtures, logs, seeders, or docs. Keep it in ignored storage.
- Approved study setup is version-controlled seed data, not database-only state ([decision 0005](docs/decisions/0005-reproducible-study-setup.md)). Catalog identity/metadata, display-title overrides, Creative break markers, and test-cell configuration must survive a fresh database through committed seeders/data files; setup-tool saves must preserve that workflow. Use stable provider/study identifiers, not local database IDs. Never commit credentials, signed playback URLs, participant records, or runtime telemetry.
- Validate study-setup changes from a disposable database with `php artisan migrate:fresh --seed`, then check the restored configuration, rather than relying on an already-populated local database. This command drops all tables: confirm the target is disposable and obtain explicit approval before resetting the owner's database. Normal deployment uses `php artisan migrate --seed`. Restoring setup from seed data must not depend on Vimeo and must be repeatable.
- Store durable setup rows in ordered CSV files under `database/seeders/`; numeric filename prefixes define dependency order ([decision 0006](docs/decisions/0006-ordered-csv-seeds-and-playback-refresh.md)). Setup saves must preserve reviewable CSV data as well as update the database. Seed stable Vimeo video IDs/API paths and folder identity, not signed delivery URLs. Signed playback links and their expiry belong in the runtime database. `migrate --seed` refreshes playback links for seeded assets as the last step of seeding (skipped with a warning when no Vimeo token is configured); a scheduled job renews links before they expire. Schema migration files never call Vimeo.
- Seed CSVs live in `config('dev.seed_data_path')` (`database/seeders/data/`). A setup save runs through `App\Support\SeedFiles::transaction()`, listing every CSV and image it writes, so a failure anywhere rolls back the database and restores those files. It holds one host-wide file lock from snapshot to commit or restore, so overlapping saves cannot restore stale files; see `App\Support\MediaAssetCatalogCsv` for the CSV side. Each seeder validates every row and fails with file and line. `Tests\TestCase` points that path at a temporary directory, so tests never touch committed seed data.
- Never claim something is saved or done without reading it back. A save verifies the database and CSV contents after writing and fails loudly on a mismatch (see `App\Actions\ReplaceCreativeBreaks`). Every value a page shows as stored must come from a real database read, not from the submitted input or client state.
- Nuevo vendor files in `public/vendor/videojs-nuevo/` are unmodified copies from the archives in `storage/plugins/` ([decision 0007](docs/decisions/0007-nuevo-vendor-files-and-license.md)). Never edit them; wrap behavior in application code. For Video.js core APIs use Context7 (`/videojs/video.js`). Nuevo is not indexed there, so fetch the specific nuevodevel.com page when needed and record only the options this app relies on, with source links, in the handoff doc. Do not mirror vendor documentation into the repository.
- Before UI or design work, read [PRODUCT.md](PRODUCT.md) and use the `impeccable` skill. Keep participant screens minimal and development-team tools visually consistent.
- Routes belong to one of three areas ([decision 0003](docs/decisions/0003-route-areas-and-dev-shell.md)): `/dev` setup tools for the development team (laptops, no sign-in while local-only), `/admin` live study monitoring, and participant routes. Participant pages work on phones and laptops, stay minimal, and never offer scrubbing or show study configuration.
- Every `/dev` page renders inside `<x-dev.layout>` and has an entry in `config/dev.php`. That registry is the only source for the navigation bar and the `/dev` overview; `DevNavigationTest` fails when a page is missing from it.
- Build one implementation per capability, such as the video player, the Vimeo client, and Creative break scheduling, and vary it through options. Do not copy a module to make a variant for another page or route area.
- The owner normally keeps `composer run dev` running, which serves the app and runs Vite hot reload and asset builds. Do not start another server or run `npm run dev`; check that the existing one responds first. For browser testing, read `APP_URL` from `.env` and load pages from that address. Locally it is `http://127.0.0.1:8000`, but on a test server it differs, so never hard-code a host or port.
- The `netflix-bxc-decision-desk` canvas (`.github/extensions/netflix-bxc-decision-desk/`) lists open decisions, open questions, blocked issues and items waiting on the owner, all read live from GitHub and git. It is a view, not a second tracker. When the owner asks you to check the desk, call `get_desk` with `awaitingAgentOnly: true` and answer each item with `reply`. Discussion stays private to the desk. Only the owner posts final answers to GitHub, so never post them for the owner. Run its tests with `node --test .github/extensions/netflix-bxc-decision-desk/desk.test.mjs`.

=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
