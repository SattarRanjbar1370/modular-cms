# Modular CMS

Modular CMS is a lightweight, open-source content management system built on Laravel and MySQL. It is designed for independent websites that need web-based installation and updates on shared hosting without SSH, Composer, Node.js, or Artisan at runtime.

The first product site will be built on this CMS, but the core is intentionally independent of any one site, brand, theme, or content set.

## Current status

This repository contains the Phase 1 foundation:

- architecture and security decisions;
- a clean Laravel project boundary;
- deployment, installer, updater, recovery, backup, and diagnostics boundaries;
- versioned-database design notes;
- GitHub Actions readiness;
- no site-specific content, credentials, private backups, or production files.

Feature implementation starts only after the Phase 1 review is approved.

## Local development

Requirements: PHP 8.3+, Composer, MySQL 8+/MariaDB-compatible server, Node.js/npm for asset builds, and a web server configured with `public/` as the document root.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000). Keep database credentials and `APP_KEY` in `.env`; this file is ignored by Git. See [`docs/LOCAL_DEVELOPMENT.md`](docs/LOCAL_DEVELOPMENT.md) for the complete setup and verification guide.

The web installer and updater are deliberately designed for hosts where these development tools are unavailable at runtime. See `docs/INSTALLER_UPDATER.md`.

## Documentation

The design record is in [`docs/`](docs/): scope, source audit, architecture, database boundaries, installer/updater design, themes, security, roadmap, local development, and changelog.

## License

The project is released under the MIT License. Third-party notices remain the responsibility of each bundled dependency and are reviewed before assets are added to a release.
