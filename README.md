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

## Verification

```sh
composer test
npm run build
```
