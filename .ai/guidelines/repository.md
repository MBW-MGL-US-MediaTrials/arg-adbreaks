# Repository Guidance

- Follow [CONTRIBUTING.md](CONTRIBUTING.md) for Git and GitHub operations.
- Before media integration work, read the [Vimeo and Nuevo handoff](docs/vimeo-nuevo-handoff.md). Treat source-project findings as reference knowledge, not verified APIs or implemented features.
- Confirm playback scope and discuss Creative pod/test-cell design with the owner before implementation. Do not port casting architecture.
- Use "creative" in all code, routes, CSS classes, HTML attributes, file names, and database names. Never use "ad" or "ads", because ad blockers match on those words and can break playback. The owner may say "ad" in conversation; it means Creative. Where a third-party API requires an ad-named option (for example, a Nuevo setting), wrap it behind a creative-named boundary.
- The earlier `va_nr_26` application is reference knowledge, not a codebase to port. Reuse a component from it only when it is small, self-contained, free of casting, schedule, stitched-HLS, and old survey-contract coupling, and covered by tests here. Bring in one component per pull request, name the source file, and list what was removed or changed. Do not bring over code that would later need undoing.
- When the owner makes a significant technical or product decision, record it in [docs/decisions/](docs/decisions/README.md) using the template there.
- Never commit participant data that can identify a person (for example, IP addresses), including in fixtures, logs, seeders, or docs. Keep it in ignored storage.
- Before UI or design work, read [PRODUCT.md](PRODUCT.md) and use the `impeccable` skill. Keep participant screens minimal and development-team tools visually consistent.
- Routes belong to one of three areas ([decision 0003](docs/decisions/0003-route-areas-and-dev-shell.md)): `/dev` setup tools for the development team (laptops, HTTP basic auth), `/admin` live study monitoring, and participant routes. Participant pages work on phones and laptops, stay minimal, and never offer scrubbing or show study configuration.
- Every `/dev` page renders inside `<x-dev.layout>` and has an entry in `config/dev.php`. That registry is the only source for the navigation bar and the `/dev` overview; `DevNavigationTest` fails when a page is missing from it.
- Build one implementation per capability, such as the video player, the Vimeo client, and Creative pod scheduling, and vary it through options. Do not copy a module to make a variant for another page or route area.
