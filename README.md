# Netflix-BrandXContent-2026-Laravel
This repo holds the laravel application for working with the media files and serving the media experience

## Local development

The application uses Laravel 13 with SQLite by default. Install PHP 8.3 or
newer, Composer, and a Node.js version supported by Vite 8 (20.19+ or 22.12+).

From the repository root:

```sh
composer setup
composer run dev
```

Open http://localhost:8000. The setup command installs dependencies, creates
the local `.env`, generates the application key, runs migrations, and builds
the frontend assets. Keep `.env` and the local SQLite database out of Git.

## Laravel Boost

Laravel Boost is installed as a development dependency and configured for
GitHub Copilot in VS Code. Its local MCP server is defined in
[.vscode/mcp.json](.vscode/mcp.json); reload VS Code if it does not appear.
Run `php artisan boost:update` to refresh the generated guidelines and skills.

## Verification

```sh
composer test
npm run build
```

## Contributor and integration guidance

- [Git and GitHub workflow](CONTRIBUTING.md)
- [Vimeo and Nuevo integration handoff](docs/vimeo-nuevo-handoff.md)
