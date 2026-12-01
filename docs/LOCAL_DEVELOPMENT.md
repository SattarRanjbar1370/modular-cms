# Local Development

This guide covers a local development setup for Modular CMS. Runtime secrets and database passwords belong in `.env` only; `.env` is ignored by Git and must never be committed.

## Requirements

- PHP 8.3 or newer with `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `dom`, and `libxml` enabled
- Composer
- MySQL 8+ or a compatible MariaDB server
- Node.js and npm for frontend asset builds

## First-time setup

From the project root:

```bash
composer install
cp .env.example .env
php artisan key:generate
```

On Windows PowerShell, use `Copy-Item .env.example .env` instead of `cp`.

Set the local database connection in `.env` and use a database and database user dedicated to this project. A typical local configuration uses:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=modular_cms_local
DB_USERNAME=your_local_user
DB_PASSWORD=your_local_password
```

Run the versioned schema migrations:

```bash
php artisan migrate
```

Install and build the frontend assets:

```bash
npm install
npm run build
```

## Run the application

Use the project-specific local port 8000:

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000). If a browser or system proxy returns an incorrect local status, bypass the proxy for loopback addresses or use the browser directly; the application itself must return HTTP 200.

## Verification

```bash
php artisan test --compact
vendor/bin/pint --test --format agent
composer validate --strict
composer audit --locked
```

The production asset build is verified with `npm run build`. The optional `fontaine` package is not required for a successful build; install it only if optimized font fallbacks are needed.

## Service Worker and browser state

The repository does not ship a Service Worker. Service Worker registrations are scoped to an origin, so an older project using another hostname or port cannot control this URL. If a browser still shows stale content, inspect and clear the registration for the exact local origin from browser site settings, then reload the page.

## Local safety

- Do not use another project's database for local migrations.
- Never commit `.env`, database dumps, backups, logs, or generated secrets.
- Do not run `migrate:fresh` against a shared or existing project database.
- The local server, installer, updater, and recovery flows are separate concerns; this guide does not enable production deployment.
