# Netflix-BrandXContent-2026-Laravel
This repo holds the laravel application for working with the media files and serving the media experience

## Local development

The application uses Laravel 13 with SQLite by default. Install PHP 8.5 or
newer (the minimum in `composer.json`), Composer, and a Node.js version
supported by Vite 8 (20.19+ or 22.12+). The example environment uses Redis
for sessions and cache; start a local Redis service and enable the PhpRedis
extension. SQLite still stores study data and queued jobs.

From the repository root:

```sh
composer setup
composer run dev
```

Open http://localhost:8000. The setup command installs dependencies, creates
the local `.env`, generates the application key, runs migrations, and builds
the frontend assets. Keep `.env` and the local SQLite database out of Git.

For local development without Redis, set `SESSION_DRIVER=database` and
`CACHE_STORE=database` in `.env`. Existing deployments keep their current
settings until their environment is updated.

### Redis on a shared server

Use a private, authenticated Redis instance with persistence enabled for
sessions. Assign each deployment its own pair of Redis databases via
`REDIS_DB` (sessions) and `REDIS_CACHE_DB` (cache). Laravel's `cache:clear`
flushes the entire cache database, regardless of key prefixes. Don't share
that database with any other deployment or with sessions. Don't use
`cache:clear --locks` when cache locks share the session database.

To move a live study, pause new traffic and let in-flight requests finish
before copying unexpired sessions. Preserve each session ID, payload and
remaining lifetime, and keep the application key and session-cookie settings
unchanged. Changing `SESSION_DRIVER` alone does not migrate sessions.
Switch `SESSION_DRIVER` and `CACHE_STORE` to `redis`, rebuild the config
cache, and verify that an existing session and playback-event save still
work before resuming traffic. Changing cache stores also resets cached
state, including the scheduled Vimeo renewal marker; the next hourly
invocation can therefore run a renewal.

### SQLite

SQLite connections use WAL journaling, a 5-second busy timeout,
and `IMMEDIATE` transactions so concurrent participant writes can wait for
the lock. `synchronous=FULL` keeps acknowledged commits durable across OS
crashes and power loss. In WAL mode, `NORMAL` can lose recent acknowledged
writes; the participant browser will not resend them.
Override them with `DB_JOURNAL_MODE`, `DB_BUSY_TIMEOUT`, `DB_SYNCHRONOUS` and
`DB_TRANSACTION_MODE`.

For maintenance, run this from the deployed application directory with the
same environment and config cache as the application. It resolves the
effective SQLite path (including `DB_DATABASE` or `DB_URL`) without opening
the database. It stops if the configured source is not an existing file:

```sh
db_path=$(php artisan tinker --no-interaction --execute '
    $connection = DB::connection();
    if ($connection->getDriverName() !== "sqlite") {
        throw new RuntimeException("The default connection is not SQLite.");
    }
    $path = realpath($connection->getDatabaseName());
    if ($path === false || ! is_file($path)) {
        throw new RuntimeException("The configured SQLite file does not exist.");
    }
    echo $path;
')
```

To convert an existing database before deploying this change, run the
following while traffic is quiet. Confirm it prints `wal`:

```sh
test -f "$db_path" &&
    sqlite3 -bail -cmd '.timeout 10000' "$db_path" 'PRAGMA journal_mode=WAL;'
```

To back up a WAL database, use SQLite's backup command rather than copying
the main file alone, which can miss recent writes. The example creates a
new private backup directory; move the verified backup to protected storage:

```sh
test -f "$db_path" &&
    backup_dir=$(mktemp -d) &&
    sqlite3 -bail -readonly -cmd '.timeout 10000' "$db_path" \
        ".backup '$backup_dir/study.sqlite'" &&
    sqlite3 -bail -readonly "$backup_dir/study.sqlite" \
        "PRAGMA quick_check; SELECT name FROM sqlite_schema WHERE name = 'playback_events';"
```

Confirm the backup check prints `ok` and `playback_events`.

### Development-team access

With `APP_ENV=local`, `/` is the study portal; in other environments it is a
short public landing page with a staff sign-in link. The portal links to `/dev`, the
planned `/admin` area, and a `/respondent` overview for staff. To add a Dev
tool to the portal, Dev overview, and Dev header, register its named route in
`config/dev.php`; there's no homepage template to update.
The portal heading uses `APP_NAME`, shows the current environment, and puts
the checked-out branch first in the browser tab when Git metadata is available.
It also shows the short commit and can identify an exact tag on a detached
checkout. Deployments without a Git checkout can set `APP_RELEASE=v1.1`.
`GET /version` reports the same release and short commit as JSON in every
environment, including production, so you can confirm which tag a server runs
without opening the local-only portal.
Hover or focus a slice of the study dial to preview its menu. Click, tap, or
press Enter on a slice to open that area's overview directly. The local
Respondent flowchart reads top to bottom: store the assignment, open the
experience, return to the survey, and retrieve results. Each step shows its
primary endpoint; open a step for details and links into Dev's API testing tool.

The portal at `/` and the `/respondent` overview remain local-only. The survey
API and live respondent routes are unchanged.

With `APP_ENV=production`, open `/dev` or `/admin` directly over HTTPS. The
browser prompts for the [seeded administrator](#bootstrap-administrator-account)
username and password. The same gate covers Dev pages, background requests,
and writes. Both areas show an amber **Live production** warning after sign-in.
Serve production over HTTPS only and make sure the web server forwards the
`Authorization` header to PHP.

Local access remains password-free. In other non-production environments
`/admin` stays unavailable, and `/dev` remains unauthenticated. Add access
control before exposing a non-production deployment beyond a local machine.

### Study images and Vite

Pause Creative uploads (6:5) are committed source assets in
`resources/images/pause-creatives/`, named by the pause Creative's stable key.
Content thumbnails (2:3 portrait) are chosen on `/dev/catalog`. Each approved
Content keeps several candidates in `resources/images/content-thumbnails/{content_id}/`
and `015_content_thumbnails.csv`, with one assigned
([decision 0011](docs/decisions/0011-content-thumbnail-candidates.md)). Content
without an approved Content ID keeps one thumbnail named by Vimeo video ID.
Content without a thumbnail can't be previewed with a pause Creative. The composed pause
Creative's visual target is in
[`docs/reference/pause-creative/`](docs/reference/pause-creative/).
For visual QA, the Dev **Pause Creatives** tab previews the playback fill and
fade without the Content box. Click a preview to open the original image.

The Laravel Vite plugin registers both image trees through its `assets`
option. The app prefers Vite URLs. If a new image isn't in the build yet,
Laravel serves it directly from the source image directory. Uploads don't
start a build. On a server using built assets, replacing an image that's
already in the manifest under the same filename still requires a rebuild to
show the replacement. Build as usual for deployments so images get
fingerprinted URLs. Commit the image and updated seed CSV together; build
outputs remain ignored. See [the image fallback decision](docs/decisions/DEC-20261118T201044Z-basalt-pavilion.md).

For a server deployment under a subdirectory, set both URL values in `.env`
before building:

```dotenv
APP_URL=https://example.com/projects/nf_bc_26
ASSET_URL="${APP_URL}"
```

Then run `npm run build` and `php artisan optimize`. `APP_URL` alone does not
prefix URLs embedded by Vite, including the inline font CSS from `@fonts`;
`ASSET_URL` keeps them under the application's subdirectory. Rebuild after
changing the asset base. A deployed build does not need a running Vite server.

### Survey media-experience proof of concept

Run `php artisan migrate` to add the runtime experience/event tables. No survey
package or authentication dependency is required. The round trip is described in
[DEC-20261118T142919Z-basalt-walkway](docs/decisions/DEC-20261118T142919Z-basalt-walkway.md):
One person is identified by `respondent_id`; each run has a separate ULID that
stays internal to Laravel.

**Local proof of concept only:** both survey APIs are unauthenticated by owner
decision. Hiding survey calls from participants does not secure an endpoint.
Restrict deployment until access control and privacy/retention safeguards are
agreed. Keep IDs, runtime events, local databases and signed media URLs out of
source control.

For browser-based testing, use **API testing** at `/dev/api-testing`, which acts
as the survey. Choose an active Content and a test cell, enter a synthetic
respondent ID, survey state and optional list, then send the assignment. The
tool shows a live payload preview and the last actual request, HTTP status and
JSON response. **Open entry link** follows the same link the survey uses; press
Continue there, or let it return automatically when `SURVEY_AUTO_REDIRECT=true`,
to come back to the tool with the state. In `/dev` → **Survey return**, choose
**Internal** to return to `/dev/api-testing`, which shows the returned state
and fills in the post-media query, or **External survey** and save an HTTPS
endpoint. The form suggests the current Decipher endpoint. Query by
respondent ID only. The allowed IDs callout shows approved Content IDs and
configured Test Cell IDs. Each API section lists its
endpoint, fields, usage notes and response codes. Empty setup, rejected
assignments and network/non-JSON errors are displayed rather than simulated.
The pre-media call is never automatically retried, because each successful POST creates a
new run.

The survey uses two separate server-to-server APIs, with the browser redirect
between them:

- **Store Media Experience Parameters** (`POST /api/v1/store-media-experience-parameters`): the survey
  sends the respondent's assignment before redirecting.
- **Get Media Experience Results** (`GET /api/v1/get-media-experience-results`): the survey
  reads what happened during the experience after the respondent returns.

1. Store Media Experience Parameters: `POST /api/v1/store-media-experience-parameters`, with JSON:

   ```json
   {
     "respondent_id": "synthetic-person-001",
     "list": "panel-a",
     "test_cell_id": "test1",
     "content_id": "love_is_blind"
   }
   ```

   `list` is optional. `test_cell_id` is the stable survey value in
   `100_test_cells.csv`, not the test cell's internal database primary key. `content_id` must be
   one of the research team's approved Content IDs (`App\ApprovedContent`):
   `love_is_blind`, `the_ultimatum`, `his_and_hers`, `missing_you`, `bridgerton`,
   `ginny_and_georgia`, `my_life_with_the_walter_boys`, `virgin_river`,
   `i_will_find_you` and `fool_me_once`. Vimeo video IDs are not accepted. Each
   ID is mapped to one Vimeo Content video in `/dev/catalog`; the mapping is the
   `content_id` column of `010_media_assets.csv`. The assigned Content must be
   mapped and active, and the combination must be playable. Unknown, unmapped or
   invalid assignments return `422`, with no experience created.

   Returns `201` with only `respondent_id` to confirm the assignment. **Every POST
   creates a new experience**, including repeated payloads; do not
   automatically retry this call unless a new run is intended. Laravel stores the
   survey's assignment without randomizing.

2. Send the browser to `{APP_URL}/experience?uuid={respondent_id}&state={state}`.
   The app opens that respondent's newest experience that has not yet returned
   to the survey, keeps `state` encrypted with it, and redirects to a clean
   `/experience` URL held in the session. There is no experience to open, and
   the link returns `404`, when every experience has already returned. The
   link returns `422` if a supplied `state` is invalid. If omitted, the app uses
   any previously saved state for that run.

3. After the completion trigger, the browser returns with a `303` to
   the configured destination. For external survey returns, the app appends
   `state` when available (`?state=…` or `&state=…`; any `#fragment` is kept).
   As in VideoAmp, `SURVEY_AUTO_REDIRECT=false` (default)
   waits for Continue; `true` returns automatically through the same protected
   form. Each experience returns only once. The saved setting takes precedence
   over `SURVEY_RETURN_URL` and is restored from `120_survey_return_settings.csv`
   when seeded. Until a setting is saved, the environment URL is still used;
   without it, non-production uses `/dev/api-testing` and production refuses to
   return. When **Internal** is explicitly saved, production shows a completion
   page instead of opening the dev tools. Use an endpoint without credentials or
   participant-specific values in this version-controlled setting.

4. Get Media Experience Results:
   `GET /api/v1/get-media-experience-results?respondent_id=synthetic-person-001`,
   returning:

   ```json
   {
     "pause_creative_appeared_in_time_window": true,
     "pause_creative_visible_seconds": 4.25
   }
   ```

   `respondent_id` selects that respondent's newest experience, regardless of
   `list`. Before any appearance the values are `false` and `0`. Unknown IDs
   return `404`. The survey never sends or receives the internal run ULID.

   The boolean is true if the first appearance was recorded at or before the
   run's window of actual Content playback. Pauses, buffering, seeks, and
   Creative breaks do not advance the window. Visible seconds still count
   across the entire run, including appearances after the window. Older runs
   without a recorded first-appearance time return `false`, even if they have
   visible seconds.

The **Experience defaults** section at `/dev` saves the skip button and delay,
pause delay, pause prompt and its start time, **Continue after** (initially 5
seconds), the pause Creative window (initially 600 seconds), and the pause
Creative limit (initially 1 appearance
per run; 0 turns off both the pause Creative and its prompt; each appearance
is reserved before it shows, so reloading cannot exceed the limit). A reservation
still counts if playback resumes before the pause Creative can appear. Existing
runs with a recorded appearance keep that appearance when upgraded. Each new
respondent run keeps the settings in effect when it is stored. On
`/dev/preview`, blank number fields and **Default** choices
inherit the shared values; changing them affects only that preview. The preview
reports the window result without creating or modifying a respondent run.
Saving shared defaults also updates
`database/seeders/data/110_experience_defaults.csv` for reproducible setup.

Survey clients migrating from the previous contract must make these changes:

- Replace `POST /api/v1/media-experiences` with
  `POST /api/v1/store-media-experience-parameters`. Send `respondent_id` instead
  of `id` and `test_cell_id` instead of `test_cell`. The response no longer
  includes `watch_url` or an experience ID.
- Replace `GET /api/v1/pause-creative-stats` with
  `GET /api/v1/get-media-experience-results?respondent_id=…`. Look up results by
  `respondent_id` only. Read `pause_creative_appeared_in_time_window` instead
  of `pause_creative_appeared`.
- Replace `/respondent/{experience}/watch` with
  `/experience?uuid={respondent_id}&state={state}` (URL-encode both values).
  The player now submits `POST /experience/return` in place of the old
  `/respondent/{experience}/thank-you` page and redirects to the configured
  survey URL.

The watch page uses the shared Nuevo player and test-cell schedule. It and
**Preview Content + Test Cell combination** (`/dev/preview`) share the composed
pause Creative frame, including its Resume button.
Hiding that frame records a telemetry event; a failed resume
also restores the player controls and displays an error. Controls remain
provisional, not the final participant control design.

Continue appears after the configured seconds of wall-clock Content playback
(not pauses, buffering, seeks or Creative playback), including at different
playback speeds. Set **Continue after** to 0 for no wait.
Clicking it saves final telemetry before returning to the survey. With
`SURVEY_AUTO_REDIRECT=true`, reaching the trigger does the same without a click;
Continue appears only to retry a failed final save. Reloading `/experience`
after completion shows a short finished page with a Continue button.
`/dev/preview` uses the shared Continue delay unless you override it for that preview.

Playback telemetry records play/pause/seek/stall/end/error, Creative starts,
completions/skips/errors, pause Creative show/hide, fullscreen, focus, document
visibility, player/viewport dimensions and player intersection ratio. Pause
Creative exposure requires a loaded image, a visible document and some image
area in the viewport. It is cumulative elapsed time, not area-weighted time.
Hidden-tab and fully offscreen time do not count. Browser APIs cannot reliably
detect another window covering the player or measure attention.

Ordered event batches are acknowledged and retried without double-counting.
Opening another watch page for the same experience invalidates the previous
page's writes; reloads preserve acknowledged totals. A crash or forced browser
termination can lose pending data. Client measurements are not fraud-resistant.
Setup is resolved by stable identifiers at each page load, not frozen as a
versioned schedule.

Controls, the completion rule and five-second constant are provisional; per-cell
Continue configuration and final study behavior remain open. See
[decision 0010](docs/decisions/0010-media-experience-proof-of-concept.md).

Focused checks:

```sh
php artisan test --compact tests/Feature/MediaExperienceTest.php tests/Feature/Dev/SchedulePreviewTest.php
php artisan test --compact tests/Feature/Dev/RespondentToolTest.php tests/Feature/DevNavigationTest.php
node --test tests/playback-clock.test.mjs tests/creative-schedule.test.mjs tests/respondent-playback.test.mjs tests/respondent-tool.test.mjs
npm run build
```

### Bootstrap administrator account

The default seeder creates the administrator account used for production staff
access. Set `DEV_ADMIN_PASSWORD` in the environment, then run:

```sh
php artisan migrate --seed
```

The default username is `admin`, configurable with `DEV_ADMIN_USERNAME`;
`DEV_ADMIN_EMAIL` sets the account's email. On production, keep
`DEV_ADMIN_USERNAME` set to the seeded account's username. Sign-in checks
the stored password hash, not the bootstrap environment variable.

The seeder hashes the password and creates the account only if its username
does not exist. Re-seeding never resets an existing account's password. Missing
bootstrap credentials fail explicitly; no password is built into the codebase.
Use a strong, unique password outside local development.

Plain `php artisan migrate` does not run seeders. Use `migrate --seed` or
`db:seed` to restore the committed study setup and refresh its playback links.
To discover new videos, use **Sync with Vimeo** on `/dev/catalog` or run
`php artisan media:sync`. The button starts the sync during HTTP request
termination without a separate queue worker.

### Reproducible study setup

Approved setup belongs in committed seeders and their data files, not only in
a developer's database. This includes catalog identities and durable metadata,
display titles, Creative break timestamps, and test-cell Creative assignments.
See [decision 0005](docs/decisions/0005-reproducible-study-setup.md) for the
required save, review, and restore workflow.

The development validation baseline is a clean rebuild on a **disposable**
database:

```sh
php artisan migrate:fresh --seed
```

**This drops all tables.** Confirm the configured database first; agents must
obtain explicit approval before resetting the owner's database. Never run this
against a shared or live study database. On an existing deployment, use
`php artisan migrate --seed` instead.

Restoring the approved setup must not depend on Vimeo. Credentials remain
environment-supplied; signed playback links and participant/runtime data are
not seed data.

The chosen format is ordered CSV files in `database/seeders/data/`, with numeric
filename prefixes defining dependency order. Setup saves must preserve those
files for review and commit. Seed stable Vimeo IDs and API/folder locations,
not signed playback links. See
[decision 0006](docs/decisions/0006-ordered-csv-seeds-and-playback-refresh.md).

The catalog is the first dataset: `010_media_assets.csv`. Every catalog sync
and every title or active-state save on `/dev/catalog` rewrites it, in the same
database transaction, so the database and the file never disagree. Review the
diff and commit it with the change. `MediaAssetSeeder` restores it, upserting
by Vimeo video ID and stopping with the file name and line number on a malformed
row. Tests write to a temporary copy (see `tests/TestCase.php`), never the
committed file. Its `frame_rate` column is the highest frame rate Vimeo reports
across the video's MP4 renditions (lower renditions are often encoded at a lower
rate); `/dev/creative-breaks` uses it to step one frame at a time.

Creative break positions follow in `020_creative_breaks.csv`: one row per break with
the Content's Vimeo video ID, position (1..n) and `at_seconds` (millisecond
precision). `CreativeBreakSeeder` makes the table match the file exactly, and
rejects rows for unknown or non-Content videos, gaps in positions, times that do
not increase, and times at or past the end of the video. The `/dev/creative-breaks`
page writes this file and the database together on every mark, edit, or delete,
then reads both back and reports an error if either differs.

Creative pods follow in `060_creative_pods.csv` (one row per pod: its generated
ULID key and its description) and `070_creative_pod_creatives.csv` (each pod's
Creatives by Vimeo video ID, in play order from 1). `CreativePodSeeder` makes
the tables match the files exactly, and rejects keys that are not lowercase
ULIDs, repeated descriptions, pods without Creatives, gaps in play order, and
rows for unknown or non-Creative videos. The `/dev/creative-pods` page writes
both files and the database together on every save or delete, then reads them
back. A pod that plays in any Creative pod lineup cannot be deleted. If a
catalog sync reclassifies an assigned Creative as Content, the pod editor
marks it unavailable and requires you to replace or remove it before saving. See
[DEC-20261117T214511Z-cork-doorway](docs/decisions/DEC-20261117T214511Z-cork-doorway.md).

Creative pod lineups follow in `080_creative_pod_lineups.csv` (one row per
lineup: its generated ULID key and its description) and
`090_creative_pod_lineup_pods.csv` (lineup key, break number, play order from 1,
and pod key). Break 1 is each Content's first Creative break, break 2 its
second, and so on; a break number with no rows plays nothing.
`CreativePodLineupSeeder` makes the tables match the files exactly, and rejects
keys that are not lowercase ULIDs, repeated descriptions, unknown pods, rows for
one lineup that are not listed together, and break numbers or play order that
do not increase. The `/dev/creative-pod-lineups` page writes both files and the
database together on every save or delete, then reads them back. A lineup that a
test cell uses cannot be deleted. Full seeding restores pods, lineups, and test
cells in one transaction so a later seed error does not leave broken assignments. See
[DEC-20261117T224401Z-pine-frame](docs/decisions/DEC-20261117T224401Z-pine-frame.md).

Pause Creatives follow in `030_pause_creatives.csv` and test cells in
`100_test_cells.csv`. The test cell ID is its only display identifier; there is
no separate label. A test cell sets its pause Creative and its Creative pod
lineup; in this study every test cell uses the same lineup. Playback plays the
cell's lineup pods for each break in order. A blank lineup key in the CSV
preserves a migrated, unassigned cell until it is edited in `/dev/test-cells`;
editing requires choosing a lineup, and playback is blocked until one is set.
`/dev/preview` warns, without
blocking playback, when a Content's break count differs from most study
Content, when the lineup has pods for a break the Content does not have, and
when a break has no pods in the lineup.

`php artisan migrate --seed` restores the CSV setup, then refreshes playback
links for seeded assets and stores their Vimeo-supplied expiries in the
database. Without a Vimeo token the refresh is skipped with a warning. A Vimeo
failure is reported and does not undo the restored setup. Schema migration
files never call Vimeo.

In production, configure `VIMEO_ACCESS_TOKEN` and have one scheduler invoke
`php artisan media:refresh-playback --scheduled` hourly as the app user. For
example, in the app user's crontab (substitute the actual paths):

```cron
0 * * * * cd /path/to/app && /path/to/php artisan media:refresh-playback --scheduled
```

No every-minute Laravel scheduler or queue worker is required. After success,
the next 11 hourly invocations skip renewal without calling Vimeo. A failure
returns a nonzero exit status and leaves renewal due for the next hour; monitor
command failures. Use a persistent cache store (for example, `redis` or
`database`) to preserve the cadence across invocations.

Each output line starts with a UTC timestamp. A renewal lists every video it
checked as refreshed (with the new HLS/MP4 expiry), skipped (Vimeo has no
playable links yet, for example while transcoding) or failed (existing links
kept), then a summary. A skipped hour states when renewal is next due. Append
the output to a log file to keep this history, for example
`>> storage/logs/playback-refresh.log 2>&1`.

Scheduled runs renew missing links and look 14 hours ahead (the 12-hour
interval plus two hours of buffer). After upgrading an existing deployment,
run `php artisan media:refresh-playback` once after migrations to check the
setup and renew links due within two hours. Both modes also check links without
a provider expiry if they were last refreshed six or more hours ago. Neither
mode discovers videos or rewrites seed CSVs. Playback requests do not call
the Vimeo API.

## Laravel Boost

Laravel Boost is installed as a development dependency and configured for
GitHub Copilot in VS Code. Its local MCP server is defined in
[.vscode/mcp.json](.vscode/mcp.json); reload VS Code if it does not appear.
The same file also adds [Context7](https://context7.com) for current
third-party library documentation, such as Video.js and Vite. It works without
an API key at a lower rate limit. To use a key, add it in your user-level MCP
configuration; never commit it.

The root [.mcp.json](.mcp.json) defines the same servers for clients that use
the `mcpServers` schema. VS Code uses the `servers` schema in
[.vscode/mcp.json](.vscode/mcp.json), so keep both files in sync when changing
server commands or URLs.

Run `php artisan boost:update` to refresh the generated guidelines and skills.

`AGENTS.md` is generated by Boost; do not edit it directly. Add project-specific
agent guidance as Markdown files in [.ai/guidelines/](.ai/guidelines/), then run
`php artisan boost:update` to compose them into `AGENTS.md`.

Third-party skills live in [.ai/skills/](.ai/skills/) and are linked into
`.github/skills/`. The [Impeccable](https://impeccable.style) design skill is
pinned to upstream commit `b4bff16` (v4.8.2) and covers UI design, critique,
and audits. To update it, reinstall from a newer commit with `--force`:

```sh
php artisan boost:add-skill "https://github.com/pbakaus/impeccable/tree/<commit>/.github/skills/impeccable" --all --force
```

Install from that exact folder; pointing at the repository root picks up test
fixtures instead of the real skill.

[PRODUCT.md](PRODUCT.md) records the product context Impeccable reads: users,
purpose, constraints, and open decisions. Update it with `/impeccable init`
when those facts change. `.github/hooks/impeccable.json` runs Impeccable's
design checks after agent edits; settings live in `.impeccable/config.json`.

## Verification

```sh
composer test
vendor/bin/pint --test
npm run build
```

[CI](.github/workflows/ci.yml) runs these checks on PHP 8.5 for every
pull request and every push to `main`.

## Contributor and integration guidance

- [Git and GitHub workflow](CONTRIBUTING.md)
- [Vimeo and Nuevo integration handoff](docs/vimeo-nuevo-handoff.md)
- [Decision records](docs/decisions/README.md)
