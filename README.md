# BoruTutor

BoruTutor uses the [official Laravel 13 React starter kit](https://laravel.com/docs/13.x/starter-kits) with Inertia, TypeScript, Tailwind CSS, shadcn/ui, Fortify and PHPUnit.

## Start on the configured Omarchy machine

Run these commands from the repository root.

```sh
systemctl --user start borututor-postgresql.service
pg_isready -h 127.0.0.1 -p 55432 -U borututor -d borututor
composer dev
```

Open [localhost:8013](http://localhost:8013). The development command starts Laravel, Vite, the queue listener and the log viewer. Press Ctrl+C to stop them, then stop PostgreSQL when finished.

```sh
systemctl --user stop borututor-postgresql.service
```

The on-demand user service runs PostgreSQL 18 with PostGIS in an isolated Alpine filesystem using Bubblewrap. Its runtime, data and private socket live under `~/.local/share/borututor/postgresql/`. It listens only on `127.0.0.1:55432`. Starting BoruTutor does not require starting any other project's database.

For DBeaver Community Edition, start the database and open the **BoruTutor** connection. Use the development password from the local `.env` when prompted.

## Install a fresh checkout

The configured machine already has the databases and both environment files. Skip provisioning there. The locked dependencies require PHP 8.4.1 or later with `pdo_pgsql`. The verified setup uses PHP 8.5, Composer 2, Node.js 26, npm and PostgreSQL 18 with PostGIS and `btree_gist`.

### Provision PostgreSQL once

On a fresh Omarchy installation, `omarchy pkg add postgresql postgis` installs the server and extensions. If you need a new native cluster, the following commands create one in a new user-owned directory. Use an unused port and never initialize over existing data.

```sh
pgdata="$HOME/.local/share/borututor-native/data"
initdb -D "$pgdata" --encoding=UTF8 --auth-local=peer --auth-host=scram-sha-256
pg_ctl -D "$pgdata" -l "$pgdata/server.log" -o "-h 127.0.0.1 -k $pgdata -p 55432" start
psql -X -h "$pgdata" -p 55432 -d postgres
```

In an administrator `psql` session on the intended server, run the following once. Choose separate random passwords at the prompts. The administrator owns the databases and extensions. Each application role can create tables in its own database.

```sql
\set ON_ERROR_STOP on
CREATE ROLE borututor LOGIN;
CREATE ROLE borututor_test LOGIN;
\password borututor
\password borututor_test

CREATE DATABASE borututor;
CREATE DATABASE borututor_test;
REVOKE ALL ON DATABASE borututor, borututor_test FROM PUBLIC;
GRANT CONNECT, TEMPORARY ON DATABASE borututor TO borututor;
GRANT CONNECT, TEMPORARY ON DATABASE borututor_test TO borututor_test;

\connect borututor
CREATE EXTENSION postgis;
CREATE EXTENSION btree_gist;
GRANT USAGE, CREATE ON SCHEMA public TO borututor;

\connect borututor_test
CREATE EXTENSION postgis;
CREATE EXTENSION btree_gist;
GRANT USAGE, CREATE ON SCHEMA public TO borututor_test;
\quit
```

For this native cluster, reuse the `pg_ctl` start command above and stop it with `pg_ctl -D "$pgdata" stop`. The user service in the first section belongs to the preconfigured machine.

### Configure Laravel

In a fresh checkout, create private local files from the templates.

```sh
umask 077
cp -n .env.example .env
cp -n .env.testing.example .env.testing
composer install
composer check-platform-reqs
```

Set `DB_PASSWORD` in each file to the corresponding role's password. Adjust `DB_PORT` in both files if needed. Generate keys **only for new files with empty keys**. Keep both files private and out of Git.

```sh
php artisan key:generate
php artisan key:generate --env=testing
php artisan config:clear
php artisan migrate
php artisan migrate --env=testing
npm ci
npm run build
composer dev
```

To use the compiled assets without Vite, run `php artisan serve` after building. If an interrupted Vite session leaves a stale `public/hot` file, confirm Vite has stopped before removing that file.

## Verify the environment

Run the checks with PostgreSQL running. Build first to generate the Wayfinder types and asset manifest.

```sh
npm run build
npm run types:check
php artisan test
```

`composer ci:check` also checks formatting, frontend lint, Pint and PHPStan.

| Purpose     | Database and login role | Local file     |
| ----------- | ----------------------- | -------------- |
| Development | `borututor`             | `.env`         |
| PHPUnit     | `borututor_test`        | `.env.testing` |

**Tests rebuild the test schema.** Keep valuable data out of `borututor_test`. PHPUnit pins the database and role. Before Laravel can refresh tables, the test harness checks the environment file, configuration and live PostgreSQL connection. It rejects cached configuration and database URL overrides. If the safety check fails, run `php artisan config:clear`, check `.env.testing` and remove conflicting shell overrides.
