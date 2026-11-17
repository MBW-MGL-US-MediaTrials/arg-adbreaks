---
version: 1
slug: "resources-views-components-dev-layout-blade-php"
primary_target: "resources/views/components/dev/layout.blade.php"
related_targets: ["resources/views/dev/index.blade.php"]
---

# Dev tools shell

Scope: every page under `/dev` (setup tools for the development team). Mode: Operate. Laptop browsers only.

Audience and job: engineers set up the study: browse synced Content and Creative, scrub each Content to mark Creative break timestamps, build reusable Creative pods, arrange pods by break in Creative pod lineups, choose each test cell's pause Creative and lineup, and preview the result. Sessions may be short or long; the team iterates on feedback.

Constraints: one navigation bar lists every destination, driven by one registry; every page uses the shared layout; one player implementation reused everywhere. `/admin` (live monitoring) and participant pages are separate surfaces with their own briefs.

## Direction contract

THESIS: The dev console is an editing suite, not an admin template: one persistent top bar with every tool, and full width left to the picture and its timeline. It refuses the sidebar-plus-cards dashboard.

OWN-WORLD: Graphite panels separated by 1px seams, as in an editing application's workspace; one playhead blue for current location and primary actions; label colours reserved for break positions; numbers and timecode always in tabular figures; compact sans at a 1.125 scale. Follows the system light or dark setting: graphite tokens name roles (950 page, 50 strongest ink) and flip together, while the video picture and its overlays stay dark in both.

STORY: An engineer opens /dev, sees every tool and which ones are still planned, jumps to one, and always knows where they are from the playhead-marked nav item.

FIRST VIEWPORT: 48px top bar: product name (link to overview) left, tool links next, environment and signed-in user right. Below: page title row with actions on the right, then the work area at full width. The overview shows a table of tools: name, purpose, status, issue.

FORM: Editing timeline, position 1 on the ordered list (pick card). seed:cde1b7aad2b2c1b5

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
