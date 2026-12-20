# BoruTutor

Use the primary development site on [localhost:8013](http://localhost:8013). The [browser regression suite](#browser-regression) exercises four fictional accounts on the isolated test connection and stops its server on exit.

For persistent setup, follow the [Platform Owner and Staff instructions](docs/privileged-identities.md). See [Staff permissions](docs/access-control.md) and [Member activities and future policies](docs/workspaces.md).

BoruTutor uses the [official Laravel 13 React starter kit](https://laravel.com/docs/13.x/starter-kits) with Inertia, TypeScript, Tailwind CSS, shadcn/ui, Fortify and PHPUnit.

The first release covers Member identity, mobile verification, password recovery, profile and security settings in [English, Amharic, Afaan Oromo, Tigrinya, Somali and Afar](docs/localization.md). The same account will support multiple marketplace activities. See the [system design and route map](docs/architecture.md), [product decisions and future acceptance checks](docs/decisions.md) and [local SMS guide](docs/sms.md).

## Public site and Owner settings

The [homepage](http://localhost:8013) accepts a subject and service area. Choosing a popular subject uses the same form. Discovery, hiring and payments are unavailable. The navigation opens information about each service. The footer links to help, FAQs, About and Contact.

After [Owner enrolment](docs/privileged-identities.md), open **Public content** in the dashboard. Choose a language, edit the structured fields, save and preview. Publishing requires confirmation. Restore a previous release from history to create a new release. Finish the current draft before restoring. Contact details are optional. The public content seeder initializes missing languages and preserves existing edits.

**Tutoring commission** lets the Owner calculate a sample in ETB, review the rate and rounding, then explicitly confirm a new policy. There is no initial rate. Previewing has no financial effect. Leave policies unpublished until the business terms are approved.

## Start on the configured Omarchy machine

Reuse the running site and worker when available. The current foreground PostgreSQL cluster uses port 55433. Set `export DB_PORT=55433` for each command shell that connects to it.

For a cold start with the default user service, use the existing private environment files. Confirm that port 55432 is free or already belongs to the BoruTutor service. A successful readiness check alone cannot identify the project.

```sh
systemctl --user start borututor-postgresql.service
pg_isready -h 127.0.0.1 -p 55432 -U borututor -d borututor
```

If another project owns that port and the BoruTutor service is stopped, run the existing BoruTutor cluster on a free port in a dedicated terminal. Leave that process running. For this alternative, use `export DB_PORT=55433` in every application, queue and test shell. No environment file edits are necessary.

```bash
umask 077
~/.local/share/borututor/postgresql/run /usr/bin/postgres -D /data -p 55433
```

For an existing checkout, back up your local database before upgrading. Verify the selected server, database and role before applying pending forward migrations. Preserve both application keys. Avoid a batch rollback after enrolment. See the [migration safeguards](docs/architecture.md).

```bash
composer install
php artisan config:clear
php artisan migrate:status
php artisan migrate
php artisan db:seed --class=ReferenceSeeder
php artisan db:seed --class=PublicContentSeeder
npm ci
npm run build
```

Only the local SMS adapter is implemented. It requires developer opt-in for both the server and worker. Enter a fresh random password of at least 24 characters at the hidden prompt. Use fictional numbers only.

```bash
export SMS_CATCHER_ENABLED=true
read -rsp 'Local inbox password ' SMS_CATCHER_PASSWORD
echo
export SMS_CATCHER_PASSWORD
composer dev
```

Open [localhost:8013](http://localhost:8013). The development command starts Laravel, Vite, the queue listener and the log viewer. Use [SMS Catcher](http://localhost:8013/sms-catcher) in a separate private window with username `developer` and your inbox password. Register a fictional member, enter the sign-up code from the matching message, then open **Settings**. Existing email-only members can [enrol a mobile](http://localhost:8013/enrol-mobile) with their original credentials and any enabled second factor. Contact email is optional. Mobile login and password recovery use a verified Ethiopian mobile number. Members can also connect Google for sign-in.

New passwords need at least eight characters, including an uppercase letter, a lowercase letter, a number and a special character. The checklist, strength estimate and confirmation update while you type. Switching among the six languages also updates visible form errors.

In **Security**, confirm your password to set up an authenticator and store the backup codes privately. Passkeys require a browser and authenticator with user verification. Use the exact `APP_URL` origin, including the port. Restart the worker after configuration changes. Follow the [SMS guide](docs/sms.md) for delivery recovery, scheduled retries, cleanup and Mailpit.

Press Ctrl+C to stop the development processes. Stop the database you started when finished. Use the first command for the user service or the second for the foreground alternative.

```sh
systemctl --user stop borututor-postgresql.service
```

```sh
~/.local/share/borututor/postgresql/run /usr/bin/pg_ctl -D /data -m fast -w stop
```

The on-demand user service runs PostgreSQL 18 with PostGIS in an isolated Alpine filesystem using Bubblewrap. Its runtime, data and private socket live under `~/.local/share/borututor/postgresql/`. The default service listens on `127.0.0.1:55432`. Starting BoruTutor does not require starting any other project's database.

For DBeaver Community Edition, start the database and open the **BoruTutor** connection. Use the development password from the local `.env` when prompted.

## Enable Google sign-in

1. Follow the [Google OAuth setup guide](https://developers.google.com/identity/openid-connect/openid-connect#appsetup) to configure the consent screen and create a **Web application** client. For local development, choose **External** and keep the app in **Testing**. BoruTutor requests only `openid profile`, which qualifies for [Google’s exception to the test-user list](https://support.google.com/cloud/answer/15549945?hl=en).
2. Register **`http://localhost:8013/auth/google/callback`** as an authorized redirect URI. For another environment, append `/auth/google/callback` to its exact `APP_URL`. Use HTTPS outside localhost.
3. Set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in the server's private `.env`. Keep both out of browser configuration. Run `php artisan config:clear` and restart `composer dev`. Without credentials, the development button is disabled and the built site hides it.
4. Existing members sign in as usual, open **Settings → Security → Connect Google** and confirm their identity. New members can select **Continue with Google**, choose a password and verify their mobile number. A matching email never links accounts. Linked members still complete any enabled two-factor challenge.

The automated Google tests use simulated provider responses. They require no Google credentials.

## Install a fresh checkout

The configured machine already has the databases and both environment files. Skip provisioning there. The locked dependencies require PHP 8.4.1 or later with `pdo_pgsql`, Fileinfo, EXIF and GD with JPEG, PNG and WebP support. The verified setup uses PHP 8.5, Composer 2, Node.js 26, npm and PostgreSQL 18 with PostGIS and `btree_gist`.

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
php artisan db:seed --class=ReferenceSeeder
php artisan db:seed --class=PublicContentSeeder
php artisan migrate --env=testing
npm ci
npm run build
```

Start the local inbox and development processes as above. To use the compiled assets without Vite, run `php artisan serve --host=127.0.0.1 --port=8013` after building if the site is stopped. If an interrupted Vite session leaves a stale `public/hot` file, confirm Vite has stopped before removing that file.

## Profile, dates and notifications

Sign in to the primary site with an existing account.

- In [Profile](http://localhost:8013/settings/profile), choose a JPEG, PNG or WebP up to 2 MiB and 12 megapixels. Use the position and zoom sliders, rotate or reset, then save. Only you can see the saved thumbnail.
- Open the bell for recent updates or [Notifications](http://localhost:8013/notifications) for the full history. Saving or removing a photo queues an update. If delivery is pending, reopen the bell after the worker processes it.
- Choose your calendar under [Appearance](http://localhost:8013/settings/appearance). Try Pagumen 6, 2015 in the converter and check that it corresponds to September 11, 2023. Changing language preserves your calendar.
- Save optional practical preferences in [Learning support](http://localhost:8013/settings/support). Clearing them and saving removes your choices. The reference seeder above can run repeatedly without reactivating retired options.

The database worker needs the `default` queue for notifications and photo cleanup. If the local AI developer mode is in use, one worker can listen on `default,ai-developer`. See [worker setup](docs/ai.md#run-openai-locally). The hourly [media cleanup](docs/architecture.md#private-photos-and-notifications) also handles abandoned uploads. Without a scheduler, inspect candidates with `php artisan media:prune --dry-run` and run `php artisan media:prune` when needed.

## Language and accessibility

Choose the globe in the header, mobile menu or **Settings → Appearance**. Try an empty registration in English, then select አማርኛ, Afaan Oromoo, ትግርኛ, Soomaali and Qafar af. Check the open errors, eight-character password guidance and show-password button. A deliberate guest selection carries through sign-in. A signed-in change updates your own account. Refresh, sign out and sign back in to check it.

Use the theme button beside the globe for Light, Dark and System. Open **Accessibility** to change text size, contrast, motion, spacing, underlines or decoration. Check **Settings → Appearance** on a member account. Guest preferences last for the session. See [the screen audit and media conventions](docs/accessibility.md) for keyboard and assistive technology checks.

Read [the localization guide and terminology reference](docs/localization.md) before adding copy. Include all six languages, labels for assistive technology and any validation or SMS messages. Run `php artisan translations:check --write` when the client schema changes and include the generated JSON with the change. Review translation accuracy separately with native speakers.

## Assistant and dynamic translation

Use the [local OpenAI walkthrough](docs/ai.md#run-openai-locally) for adult development with fictional data. On [localhost:8013](http://localhost:8013), choose **Enable OpenAI locally** and check the provider label. Questions and requested translations can cost money. Only an eligible signed-in user can confirm a proposed change to the theme, text size, contrast or motion. [Translation examples](http://localhost:8013/translation-demo) work with the assistant closed. Check that a worker listens on `ai-developer` for new developer translations.

Both features default to off. [The simulated demonstration](docs/ai.md#run-a-local-demonstration-without-credits) uses four examples and no credits. Read the [assistant design](docs/assistant.md), [translation policy](docs/localization.md#dynamic-content-translation) and [usage instructions](docs/ai.md#controlled-verification-and-usage). Controlled verification has one persistent cap for web, CLI and workers. Developer traffic uses separate daily limits. Public external processing stays disabled.

## Verify the environment

Run the checks with PostgreSQL running. Build first to generate the Wayfinder types and asset manifest.

```sh
npm run build
npm run types:check
php artisan translations:check
php artisan test
composer ci:check
composer audit
npm audit
```

`composer ci:check` also checks translation coverage, formatting, frontend lint, Pint and PHPStan.

| Purpose     | Database and login role | Local file     |
| ----------- | ----------------------- | -------------- |
| Development | `borututor`             | `.env`         |
| PHPUnit     | `borututor_test`        | `.env.testing` |

**Tests rebuild the test schema.** Keep valuable data out of `borututor_test`. PHPUnit pins the database and role. Before Laravel can refresh tables, the test harness checks the environment file, configuration and live PostgreSQL connection. It rejects cached configuration and database URL overrides. If the safety check fails, run `php artisan config:clear`, check `.env.testing` and remove conflicting shell overrides.

## Browser regression

Use the installed Playwright module and its compatible Chromium headless shell. This suite needs Bash, OpenSSL, PHP with PostgreSQL, Node, the local SMS package, available port 8014 and a fresh production frontend build. The PostgreSQL concurrency tests also need PHP `pcntl` and Unix sockets. No browser dependencies are installed by the suite.

Stop Vite and any workers using the **test** database. Run the browser suite separately from PHPUnit. It starts by running the guarded extension test, which rebuilds `borututor_test`. It uses a temporary local application key, a private inbox and the database queue. The runner checks the server's unique session cookie and authenticated inbox before submitting forms.

```bash
npm run build
PLAYWRIGHT_PATH=/absolute/path/to/node_modules/playwright bash tests/Browser/run.sh
```

Omit `PLAYWRIGHT_PATH` if Node already resolves `playwright`. The runner removes temporary media, inbox captures and screenshots on exit. Set `EVIDENCE_DIR` to a private output directory to keep selected evidence. Use `member` to run the account workflow separately from the `accessibility` and `localization` groups. The `translation` group repeats the translation portion of `ai` independently. The `public` group substitutes illustrative tutor cards only in a Playwright tab. The `publication` and `publication-disabled` groups exercise publishing and commission with simulated AI and disabled AI respectively. Use the `localization` argument for account journeys in six languages, `features` for the AI-disabled photo, calendar, notification and support journeys, `guidance` for simulated help or `access` for the four workspace identities. The suite checks all six languages, seven viewport widths, Light, Dark and System, zoom, clipboard entry, authenticator and backup-code login, and Chromium's virtual WebAuthn device. It verifies the four SMS purposes in the local inbox, including enrolment of an email-only test member. It intercepts Google authorization and simulates cancellation. A real external Google sign-in needs a separate manual check. Close local inboxes after use. Never capture codes, credentials or real member data in evidence.

## Release limits

Live SMS, device-specific passkeys and remote CI need separate verification. Keep SMS Catcher disabled outside a private loopback environment. Review Composer and npm audit results before deployment. Changes to dependencies require review. Broadcasting and marketplace, tutoring and payment workflows remain future work.
