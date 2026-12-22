# BoruTutor

Use the primary development site on [localhost:8013](http://localhost:8013). Try [tutoring requests and private proposals](#find-work-and-choose-a-tutor), [tutor discovery with fictional profiles](#try-tutor-discovery-in-isolation) or the [guardian, family and study group examples](docs/privileged-identities.md#try-the-participation-scenarios). Follow the [Phase 5 walkthrough](#member-profiles-and-tutor-verification) with fictional information or run the [browser regression suite](#browser-regression) on the isolated test connection. The suite stops its server on exit.

For persistent setup, follow the [Platform Owner and Staff instructions](docs/privileged-identities.md). See [Staff permissions](docs/access-control.md) and [Member activities and future policies](docs/workspaces.md).

BoruTutor uses the [official Laravel 13 React starter kit](https://laravel.com/docs/13.x/starter-kits) with Inertia, TypeScript, Tailwind CSS, shadcn/ui, Fortify and PHPUnit.

A Member can use one account for a basic profile and a tutor profile. The two reviews are independent. The site supports [English, Amharic, Afaan Oromo, Tigrinya, Somali and Afar](docs/localization.md). See the [system design and route map](docs/architecture.md), [product decisions and future acceptance checks](docs/decisions.md) and [local SMS guide](docs/sms.md).

## Public site and Owner settings

The development site reads its own approved listings. If it has none, the empty states are expected. An already running [fictional marketplace](http://localhost:8014) uses a separate database. Never run refresh, test suites or the demo launcher against a database in active use.

The default open book starts with a local WebP render of the [Three.js scene](resources/js/components/site/lake/scene.ts). On supported hardware the artwork animates as it comes into view. The subject, area and popular searches work independently. Choose reduced motion or simplified presentation in Accessibility for the still version. An Owner's published hero replaces the scene. To check fallback, disable WebGL in a test browser, reload, search for Mathematics and open a result.

The [homepage](http://localhost:8013) opens [Find a tutor](http://localhost:8013/tutors) with your subject or keyword and optional area. Popular subject links respect the same area selection. **Featured tutors** shows up to three currently eligible public profiles in directory order, sorted by display name and then public ID. Editorial changes leave eligibility and rates under the control of the profile and verification workflows.

After [Owner enrolment](docs/privileged-identities.md), open [Public content](http://localhost:8013/owner/content?locale=en) in the dashboard. The language of the page being edited is separate from the interface language. Edit the structured fields, save and preview. Contact details and decorative image descriptions can be left blank. The ordinary `php artisan db:seed` initializes permissions, reference data and missing releases, preserves existing edits and creates no demonstration accounts. Use the [isolated examples](docs/privileged-identities.md#explore-isolated-demonstration-accounts) to practise without changing the development homepage.

1. **Branding** lets the Owner save a logo, tab icon and homepage illustration one at a time, including optional dark variants. Use JPEG, PNG or WebP up to 2 MiB. Check the crop and both previews. Publish the branding on its own, or leave the draft for a multilingual release. Discard unpublished changes before restoring an earlier image set or choosing **Restore original artwork**.
2. Save the English headline. In **Translations**, inspect the outdated counts. Choose the affected fields and languages. For [optional AI suggestions](docs/ai.md), review the destination and any cost warning before confirming. Apply a suggestion to a private draft and explicitly review it, save corrected wording or keep an existing translation. Manual review works with AI off. Retry failed fields separately.
3. In **Publish selected languages**, choose the drafts to release. Include English when changing the source. Include the branding draft if appropriate. Preview each language and check the proposed changes. Choose a reason and confirm. One invalid version stops the entire publication. Independent publication leaves all other languages as they were.
4. **Publication history** supports comparing, previewing and restoring an earlier language release once its current draft is finished. **Restore previous group** reverses an intact coordinated release. Check the languages, branding and any drafts it will replace. Both actions create new published versions. See [translation review](docs/localization.md) and [media handling](docs/architecture.md).

**Updating existing discovery and work descriptions.** Seeding leaves existing editions and drafts intact. If an older release describes search or hiring as unavailable, review `workBody`, `howChoose` and `faqAvailabilityA` in the [English](database/data/site/en.php), [Amharic](database/data/site/am.php), [Afaan Oromo](database/data/site/om.php), [Tigrinya](database/data/site/ti.php), [Somali](database/data/site/so.php) and [Afar](database/data/site/aa.php) starter texts. Save the English draft first. Adapt those fields in each affected language, review them with a fluent speaker, preview the homepage, **How it works** and **Frequently asked questions**, then publish the selected editions together. Keep any local wording you want to retain. This can be done manually with AI disabled.

**Tutoring commission** lets the Owner calculate a sample in ETB, review the rate and rounding, then explicitly confirm a new policy. There is no initial rate. Previewing has no financial effect. Leave policies unpublished until the business terms are approved.

## Find a tutor

Search as a visitor or a signed-in Member. Use **Online across Ethiopia** for nationwide results or choose a broad area in Bahir Dar for nearby lessons. Set a subject and grade together, add a teaching language or method and choose any required learning support. For a price range or price sort, select the same pricing unit for every offer. Times describe advertised availability in Ethiopia. The volunteer filter stays empty until approved volunteer offers are available.

- Open a profile or compare up to three tutors. Check both the ETB amount and the unit before comparing prices. The advertised time and service area do not reserve a lesson or confirm a venue.
- Sign in as a Member to add or remove [Saved tutors](http://localhost:8013/saved-tutors). Each Member has a private list. A guardian link or group role gives no access to someone else's bookmarks. If a saved tutor loses eligibility, you can remove the unavailable entry.
- To appear in nearby results, save an in-person offer in [Tutor profile](http://localhost:8013/profile/tutor), then set **Nearby teaching area** to a public landmark and choose your travel radius. Use the empty option to leave nearby matching. [Review and publication](#member-profiles-and-tutor-verification) are still required.
- Nearby search tests both the visitor's radius and the tutor's coverage using PostGIS. Distances are approximate. **Use my location** is optional. A one-time location reading is rounded in the browser and expires after five minutes. Clear it or choose an area manually at any time. The device position and support checklist stay out of shareable search URLs.
- **Expand map** groups the current page's in-person offers by broad area. The circle illustrates the search radius around a manually selected area. The list and manual controls work independently of the map. The local drawing needs no external tile service, account or key.

To check a return visit, filter Mathematics by hourly pricing, sort by lowest price and open a result with Enter. Go back. Public filters, ordering and page come from the URL. The keyboard returns to the result position when it still exists. Private support and device location are deliberately short-lived.

### Try tutor discovery in isolation

With a current production frontend build, no running Vite server and a disposable `borututor_test` database, follow the [isolated launcher and sign-in instructions](docs/privileged-identities.md#explore-isolated-demonstration-accounts). Once prepared, start with `bash tests/Browser/demo.sh --serve` and open [localhost:8014/tutors](http://localhost:8014/tutors). Stop the web server and worker together with Ctrl+C. Keep the generated credentials private. Do not run schema-resetting tests alongside this demonstration.

A fresh full catalogue has 58 fictional accounts, including the previous 30. Twenty-seven public tutors qualify for search. The [24 additional profiles](database/seeders/Demo/DemoDiscovery.php) use generated adult portraits processed through the regular public portrait workflow. The [geographic examples](database/seeders/Demo/DemoServiceAreas.php) include tied distances, points exactly at 5 km and 1 metre outside it, and a closer tutor whose travel radius falls short. Pending, suspended, private and revoked examples must stay excluded. Reapplying the catalogue preserves existing decisions. In an older demonstration, Selam may have no nearby area yet. If so, sign in as `hybrid` and select Bahir Dar and 5 km under **Nearby teaching area** before trying the local search.

1. Sign in as Hana (`hana`). Choose Mathematics, nationwide online lessons, Grade 10 and Amharic. Set an hourly maximum of ETB 500 and save an offer.
2. Sign in as Almaz (`guardian`) in a different browser profile. Check that Hana's bookmark is absent from Almaz's saved list.
3. As Sami (`sami`), decline device location, choose Bahir Dar and search for Grade 11 Physics within 5 km. Require step-free access. Open Selam's profile and check the advertised formats.
4. As Selam (`hybrid`), inspect the in-person area and online availability in the tutor editor. Keep any changes you make in mind when repeating the search.

### Map data and credits

The [local map](resources/js/components/discovery/map.tsx) renders [SVG paths](resources/js/components/discovery/terrain.json) clipped and reprojected for Bahir Dar from the [public domain Natural Earth data](https://www.naturalearthdata.com/about/terms-of-use/). The layers are `ne_10m_roads`, `ne_10m_lakes` and `ne_10m_rivers_lake_centerlines`.

The airport area uses a rounded [Bahir Dar Airport location from GeoNames](https://www.geonames.org/6297263/bahir-dar-airport.html), licensed under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Other [public search anchors](app/Data/ServiceAreas.php) use [Bahir Dar city coordinates from Geodatos](https://www.geodatos.net/en/coordinates/ethiopia/bahir-dar) and the locations listed for [Bahir Dar University](https://en.wikipedia.org/wiki/Bahir_Dar_University) and [Bahir Dar Stadium](https://en.wikipedia.org/wiki/Bahir_Dar_Stadium). These points identify general areas only.

## Find work and choose a tutor

After upgrading, run `php artisan migrate` on the intended database before opening Find Work. Older requests keep their shared time window. For a new request select acceptable days, set separate windows if needed, or choose flexible availability. Monday and Wednesday can both work for **one** lesson. Expand the lesson options only when asking for more meetings.

Visitors can browse [Find work](http://localhost:8013/find-work) or open a request from the homepage. Use a subject or keyword, grade, teaching language, broad area, lesson format, learner arrangement, posting role and budget unit to narrow the list. Results include open public requests with current authority. A Member can privately [save a request](http://localhost:8013/saved-work). Signing in from a card returns to the details and leaves the action to the Member.

1. In the Member workspace, open [Tutoring requests](http://localhost:8013/requests) and [create a request](http://localhost:8013/requests/create). Choose yourself or an available learner, family or group. Check who decides and who would pay. Save a draft, check the public wording and confirm publication separately. Keep names, medical information, contact details and exact locations out of descriptions.
2. To approach one tutor privately, start from their public profile. For an existing public request use the invitation action instead. The tutor must still reply. A material change to an open request requires another review of the terms.
3. As an eligible published tutor, open the request, review the requirements and preview a proposal. Check the price unit, session length, number of sessions, frequency and any per-learner multiplier. Submit only when ready. Use the private workspace for invitations, revisions and withdrawals.
4. As the customer, compare up to three proposals, shortlist privately or send a counteroffer. Wait for the tutor's response before selecting. Review the current terms and confirm once. A conflict refreshes the result. A selected tutor leaves the agreement pending. There is no payment or reserved time.

Use the [fictional cases](docs/privileged-identities.md#try-the-hiring-scenarios) on port 8014 for practice. A development database without published requests shows an empty state. Read the [transaction and privacy rules](docs/architecture.md#requests-and-private-offers) before changing this flow.

## Review tutoring agreements

Choose one lesson, repeating lessons or custom dates. For example, select February 2027 in the Gregorian calendar, Monday and Wednesday, with local time 16:00–18:00. The preview has eight lessons. Skip 10 February for seven and select it again to restore eight. For a fixed 800 ETB month, a new repeating plan starts with equal shares selected. When revising existing terms, select the split again or enter individual amounts under custom dates. Review the exact dates, payment units and totals before accepting. A preview or signature does not hold the time.

The selected tutor and the authorized customer can open [Tutoring agreements](http://localhost:8013/agreements) from the Member workspace or their hiring outcome. Check the selected offer, payer, planned lessons, price basis and proposed total. In a family or group, check whether the price covers the roster or each learner. A learner can share specific learning arrangements separately. Private notes stay with their author.

1. For paid terms, an Owner must publish a [commission policy](http://localhost:8013/owner/commission) and [agreement conditions](http://localhost:8013/owner/conditions). The tutor must register a [prospective destination](http://localhost:8013/tutor/payout). The application makes no provider enquiry. Never enter an M-PESA PIN.
2. Either party can prepare a private draft and submit a revision. Check each lesson amount against the total. The other party can propose different terms, decline or request changes. Submission alone leaves both signatures pending.
3. Each party must review and explicitly accept the same revision. If prompted, confirm your account password and review again. A revised offer requires two fresh decisions. **Accepted · reservation pending** records agreement only. No time is reserved and no money moves.

Try the [isolated agreement examples](docs/privileged-identities.md#try-the-agreement-scenarios) or read the [storage and concurrency rules](docs/architecture.md#tutoring-agreements).

## Reserve and manage lessons

Open [My bookings](http://localhost:8013/bookings) or review an accepted agreement. As the authorized customer, check the learners, dates, amounts and lessons that must be reserved together. Confirm the selected units. A paid reservation holds time pending collection. A voluntary lesson requires separate approval. The isolated examples simulate these outcomes without a payment service.

Use the agenda or the month, week and day controls to inspect individual lessons. Either party can propose a different time. The original appointment remains protected until the other party accepts and the database can secure the new time for everyone. Cancellation requires a reason. Financially sensitive cases remain under review. See the [five-minute demonstration](docs/privileged-identities.md#try-the-booking-scenarios) and [scheduling rules](docs/architecture.md#reservations-and-the-teaching-calendar).

- Configure `BOOKING_HOLD_MINUTES` to the approved positive whole-minute limit. Without a policy, new paid reservations are blocked. Existing attempts retain their deadlines. The isolated launcher uses 60 minutes.
- Set `BOOKING_CANCELLABLE_CONDITIONS` only for reviewed condition versions allowing immediate unfunded cancellation. Supply a comma-separated list of version numbers. An empty list requires review. The test configuration permits version 1. No policy text is interpreted automatically.
- Deploy the forward migrations with PostgreSQL `btree_gist` available. Keep the database queue on the application connection and supervise `php artisan queue:work database`. Restart workers after changing code or configuration.
- Run Laravel’s `php artisan schedule:run` every minute in deployment. For local supervised testing, use `php artisan schedule:work`. One `php artisan bookings:expire` invocation handles up to 100 overdue attempts. Repeat if a backlog remains. Monitor the oldest due attempt and failed jobs. The demo has its own [guarded expiry command](docs/privileged-identities.md#try-the-booking-scenarios). No system scheduler is installed by the application.

## Messages and notification delivery

Open [Messages](http://localhost:8013/messages) from a Member workspace. Start from an eligible invitation, proposal or confirmed booking. Use the corresponding business form for price, acceptance and schedule changes. [Notifications](http://localhost:8013/notifications) offers filters, read controls and four optional categories. Reading a notice and reading the conversation are separate decisions.

For an upgraded checkout with PostgreSQL running, keep a single normal site on 8013. If it is already running, reuse it. Build while browser tests and Vite are stopped. Run the worker in another terminal to deliver stored notifications. Stop each foreground process with Ctrl+C.

```bash
npm run build
php artisan serve --host=127.0.0.1 --port=8013
```

```bash
php artisan queue:work database --queue=default
```

The default site uses authenticated HTTP. Its visible tabs refresh periodically and on focus or reconnection. With no worker, new messages remain readable and queued notices wait. Inspect `php artisan queue:failed` and address the cause before retrying an individual ID. Retrying the same stored event preserves its identity.

For actual WebSockets with [fictional accounts](docs/privileged-identities.md#try-private-messages-and-notices), use the following from a built checkout with a configured disposable test database. Stop other testing processes using that database. The interactive launcher preserves existing decisions.

```bash
bash tests/Browser/demo.sh --prepare
bash tests/Browser/demo.sh --dry-run --messaging
bash tests/Browser/demo.sh --apply --messaging
bash tests/Browser/demo.sh --serve --messaging --live
```

Open [localhost:8014](http://localhost:8014/messages) in separate browser profiles. This last command owns the temporary HTTP server, database worker and loopback Reverb on 8087. Ctrl+C stops all three. Omit `--live` for HTTP only. Bind failures call for inspecting the existing listener and stopping only your own test process. A dropped socket switches the application to HTTP. Keep the draft in the open tab and use **Refresh** if necessary. Retry an interrupted send with the offered retry control. A page reload discards an unsent draft.

### Enabling Reverb outside the demo

Use a single private environment shared by the application, the database worker and `php artisan reverb:start --host=127.0.0.1 --port=8087`. For local opt-in set `BROADCAST_CONNECTION=reverb`, `SESSION_DRIVER=database`, `REVERB_HOST=127.0.0.1`, `REVERB_PORT=8087`, `REVERB_SCHEME=http` and `REVERB_ALLOWED_ORIGINS=localhost`. Use `APP_URL=http://localhost:8013` and open that exact origin. Supply unique `REVERB_APP_ID`, `REVERB_APP_KEY` and `REVERB_APP_SECRET` values with a secure generator. Keep credentials in private server configuration only. The authenticated status response supplies the client key and address. Clear cached configuration and restart the HTTP server and worker together when changing modes. Stop Reverb and unset the opt-in overrides to return to HTTP.

For deployment, terminate TLS for HTTPS and WSS, use `REVERB_SCHEME=https`, a reachable TLS hostname and port, and explicit comma-separated browser hostnames without wildcards. Keep the internal listener private. Match the application URL to the browser origin and use secure cookies. Protect the broadcast API, turn off debug output, redact signed requests in infrastructure logs and monitor queue delays and connection limits. Check the real TLS route, firewall, allowed origins, reconnects and supervision before deployment.

## Start on the configured Omarchy machine

Reuse the running site, worker and database when available. Check which BoruTutor cluster is running. The default user service uses port 55432. For the foreground alternative on 55433, set `export DB_PORT=55433` in each command shell that connects to it.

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

For an existing checkout, back up the database and [private media](#private-evidence-and-pdf-tools) together before upgrading. Verify the selected server, database and role before applying pending forward migrations. Preserve both application keys. Avoid a batch rollback after enrolment. See the [migration safeguards](docs/architecture.md).

```bash
composer install
php artisan config:clear
php artisan migrate:status
php artisan migrate
php artisan db:seed
npm ci
npm run build
```

The discovery migrations add service areas, private bookmarks and approval records checked against existing encrypted qualification snapshots. Keep the original application key available during migration. Phase 5 migrations synchronize review permissions. `ReferenceSeeder` fills missing choices and review queues. Existing Staff need explicit [review grants](docs/access-control.md). Restart the development worker after deploying code changes so queued notifications use the new handlers.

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

The configured machine already has the databases and both environment files. Skip provisioning there. The locked dependencies require PHP 8.4.1 or later with `pdo_pgsql`, Fileinfo, EXIF and GD with JPEG, PNG and WebP support. The verified setup uses PHP 8.5, Composer 2, Node.js 26, npm and PostgreSQL 18 with PostGIS and `btree_gist`. Check the [PDF tools](#private-evidence-and-pdf-tools) before testing document uploads.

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
php artisan db:seed
php artisan migrate --env=testing
npm ci
npm run build
```

Start the local inbox and development processes as above. To use the compiled assets without Vite, run `php artisan serve --host=127.0.0.1 --port=8013` after building if the site is stopped. If an interrupted Vite session leaves a stale `public/hot` file, confirm Vite has stopped before removing that file.

## Profile, dates and notifications

Sign in to the primary site with an existing account.

- In [Profile settings](http://localhost:8013/settings/profile), choose a JPEG, PNG or WebP up to 2 MiB and 12 megapixels. Use the position and zoom sliders, rotate or reset, then save. The processed thumbnail stays private until you explicitly share it as a tutor portrait. Replacing or removing the photo invalidates the previous portrait link.
- Open the bell for recent updates or [Notifications](http://localhost:8013/notifications) for the full history. Saving or removing a photo queues an update. If delivery is pending, reopen the bell after the worker processes it.
- Choose your calendar under [Appearance](http://localhost:8013/settings/appearance). Try Pagumen 6, 2015 in the converter and check that it corresponds to September 11, 2023. Changing language preserves your calendar.
- Save optional practical preferences in [Learning support](http://localhost:8013/settings/support). Clearing them and saving removes your choices. The reference seeder above can run repeatedly without reactivating retired options.

The database worker needs the `default` queue for notifications and photo cleanup. If the local AI developer mode is in use, one worker can listen on `default,ai-developer`. See [worker setup](docs/ai.md#run-openai-locally). The hourly [media cleanup](docs/architecture.md#private-photos-and-notifications) also handles abandoned uploads. Without a scheduler, inspect candidates with `php artisan media:prune --dry-run` and run `php artisan media:prune` when needed.

## Member profiles and tutor verification

Use separate browser sessions for a fictional Member and a Staff reviewer. Upload a generated image labelled **Demo certificate**. For a disposable walkthrough, use the [isolated browser checks](#browser-regression).

1. As Platform Owner, use [Staff permissions](docs/access-control.md) to give the reviewer `reviews.view` and `profiles.review` for **Profile approval**. For **Tutor credentials**, grant `reviews.view`, `tutor_credentials.review` and `tutor_evidence.view`. The Owner can inspect access history without opening evidence.
2. As the Member, save a display name and private introduction in [Member profile](http://localhost:8013/profile). Submit for basic review. In [Profile reviews](http://localhost:8013/staff/verifications), the reviewer can record a decision without a teaching certificate.
3. In [Tutor profile](http://localhost:8013/profile/tutor), follow the completion checklist. Include an ETB rate and unit, a subject and grade, and a time slot for each format. Choose Bahir Dar for in-person lessons. Save, attach evidence to each qualification and submit.
4. As the reviewer, open the submission and each document. Try rejecting with a specific correction. The Member can read the reason, replace evidence and submit again. Reload the latest submission, inspect every file and approve that revision. An older review tab cannot approve its replacement. Check [Notifications](http://localhost:8013/notifications) after the worker runs.
5. As the Member, open the [private preview](http://localhost:8013/profile/preview). Stop here to keep the profile private. To test visitor access, choose **Publish profile** on the tutor page and open its generated link in a signed-out window. The portrait is optional and needs consent for the current photo. Choose **Hide profile** to withdraw the page. Replacing credentials also hides it and requires a new review.

See [participation and consent](docs/workspaces.md#guardians-study-groups-and-observation) for family plans, group invitations, private concerns and independent observation decisions. The dashboard uses the same Member identity throughout. Run forward migrations and restart the existing database worker after upgrading. Normal seeding creates no relationships. Only the [isolated demo](docs/privileged-identities.md#explore-isolated-demonstration-accounts) supplies example tutoring arrangements. Payments, lesson delivery and online meetings remain future work.

### Private evidence and PDF tools

Evidence accepts JPEG, PNG or static PDF up to 2 MiB per file. Images are limited to 12 megapixels and 8,192 pixels per side. PDFs may contain up to three pages. The [PDF processor](app/Services/Media/StaticPdf.php) rejects interactive content, attachments and encrypted documents. It renders pages in a temporary sandbox without network access. The viewer gets one flattened image.

On Linux the PHP process needs working Bubblewrap user namespaces and executable `/usr/bin/bwrap`, `/usr/bin/prlimit`, `/usr/bin/qpdf` with JSON v2 support and `/usr/bin/pdftoppm`. The corresponding Debian or Ubuntu packages are `bubblewrap`, `util-linux`, `qpdf` and `poppler-utils`. If the sandbox cannot run, PDF uploads fail safely. JPEG and PNG use GD. After [test setup](#verify-the-environment), run `php artisan test --filter=EvidenceDocumentTest` to exercise the sandbox with [fictional PDFs](tests/Feature/Media/EvidenceDocumentTest.php).

Keep the [private media disk](config/filesystems.php) writable by the application and worker and outside the web root. It defaults to `storage/app/media` and accepts a private `MEDIA_ROOT` override. Never expose the directory through a public storage link. Evidence is stored as an encrypted, metadata-free JPEG. The original upload is discarded. Preserve the matching application key for restores. Hourly cleanup removes expired, unreferenced files. A submitted revision stays on indefinite hold even after replacement or account deletion. Each read checks current authorization.

## Language and accessibility

Choose the globe in the header, mobile menu or **Settings → Appearance**. Try an empty registration in English, then select አማርኛ, Afaan Oromoo, ትግርኛ, Soomaali and Qafar af. Check the open errors, eight-character password guidance and show-password button. A deliberate guest selection carries through sign-in. A signed-in change updates your own account. Refresh, sign out and sign back in to check it.

Use the theme button beside the globe for Light, Dark and System. Open **Accessibility** to change text size, contrast, motion, spacing, underlines or decoration. Check **Settings → Appearance** on a member account. Guest preferences last for the session. See [the screen audit and media conventions](docs/accessibility.md) for keyboard and assistive technology checks.

Read [the localization guide and terminology reference](docs/localization.md) before adding copy. Include all six languages, labels for assistive technology and any validation or SMS messages. Run `php artisan translations:check --write` when the client schema changes and include the generated JSON with the change. Review translation accuracy separately with native speakers.

## Assistant and dynamic translation

Use the [local OpenAI walkthrough](docs/ai.md#run-openai-locally) for adult development with fictional data. On [localhost:8013](http://localhost:8013), choose **Enable OpenAI locally** and check the provider label. Questions, writing suggestions and requested translations can cost money. Only an eligible signed-in user can confirm a proposed change to the theme, text size, contrast or motion. [Translation examples](http://localhost:8013/translation-demo) work with the assistant closed. Check that a worker listens on `ai-developer` for new developer translations.

In the tutor editor, select only the text you want help with. Review or edit the suggestion before applying it to your draft, then save separately. Visitors can request translations of supported published tutor text and return to the original. Evidence and review notes stay private. Human reviewers make all verification decisions.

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

For the Phase 5 smoke checks alone, use the same build and export `PLAYWRIGHT_PATH` first if needed. Each command rebuilds the isolated test schema. Run them one at a time.

```bash
bash tests/Browser/run.sh profiles
bash tests/Browser/run.sh profile-ai
```

The [profiles check](tests/Browser/profiles.mjs) runs with AI disabled and covers the two reviews, rejection, resubmission, stale decisions, private evidence and public visibility. The [profile AI check](tests/Browser/profile-ai.mjs) uses simulated responses for writing proposals, refusals, reviewer help and on-demand translation. Neither requires an OpenAI key.

Omit `PLAYWRIGHT_PATH` if Node already resolves `playwright`. The runner removes temporary media, inbox captures and screenshots on exit. Set `EVIDENCE_DIR` to a private output directory to keep selected evidence. Use `member` to run the account workflow separately from the `accessibility` and `localization` groups. The `translation` group repeats the translation portion of `ai` independently. The `public` group checks the empty homepage, publishes three fictional profiles through the isolated review workflow, then tests real links and search results in the browser. The `cms` group stages branding, reviews five simulated suggestions, publishes and restores all six languages, and checks access controls. The `publication` and `publication-disabled` groups exercise publishing and commission with simulated AI and disabled AI respectively. Use the `localization` argument for account journeys in six languages, `features` for the AI-disabled photo, calendar, notification and support journeys, `guidance` for simulated help or `access` for the four workspace identities. The suite checks all six languages, seven viewport widths, Light, Dark and System, zoom, clipboard entry, authenticator and backup-code login, and Chromium's virtual WebAuthn device. It verifies the four SMS purposes in the local inbox, including enrolment of an email-only test member. It intercepts Google authorization and simulates cancellation. A real external Google sign-in needs a separate manual check. Close local inboxes after use. Never capture codes, credentials or real member data in evidence.

### Discovery, marketplace, agreement and scheduling checks

Use **fresh disposable test fixtures for each suite**. Stop the test server first. These tests make real changes in `borututor_test`, including language and accessibility preferences, bookmarks and a reviewer revocation. Do the read-only demonstration separately if you need the initial decisions. As with the existing browser regression suites, the following database refresh removes all previous decisions in the test database. Skip it if those decisions must be preserved. Each pair runs once with simulated AI and once with AI disabled. The marketplace tests also change requests and proposals. They require a Unix environment with `setsid` and multiple PHP CLI server workers so both browser selections can reach PostgreSQL together.

```bash
php artisan test --filter=test_required_extensions_survive_a_database_refresh
bash tests/Browser/demo.sh --test-discovery
php artisan test --filter=test_required_extensions_survive_a_database_refresh
bash tests/Browser/demo.sh --test-discovery-disabled
php artisan test --filter=test_required_extensions_survive_a_database_refresh
bash tests/Browser/demo.sh --test-marketplace
php artisan test --filter=test_required_extensions_survive_a_database_refresh
bash tests/Browser/demo.sh --test-marketplace-disabled
php artisan test --filter=test_required_extensions_survive_a_database_refresh
bash tests/Browser/demo.sh --test-agreements
php artisan test --filter=test_required_extensions_survive_a_database_refresh
bash tests/Browser/demo.sh --test-agreements-disabled
php artisan test --filter=test_required_extensions_survive_a_database_refresh
bash tests/Browser/demo.sh --test-bookings
php artisan test --filter=test_required_extensions_survive_a_database_refresh
bash tests/Browser/demo.sh --test-bookings-disabled
php artisan test --filter=test_required_extensions_survive_a_database_refresh
bash tests/Browser/demo.sh --test-messaging
php artisan test --filter=test_required_extensions_survive_a_database_refresh
bash tests/Browser/demo.sh --test-messaging-disabled
```

For an opt-in performance run, use `vendor/bin/phpunit tests/Performance/DiscoveryPerformanceTest.php` on the disposable test database. **This refreshes the test schema.** Run it before preparing any demonstration decisions you want to keep. The [harness](tests/Performance/DiscoveryPerformanceTest.php) measures seven operations with 24, 1,000 and 5,000 fictional tutors. It reports query counts, warm median timings, JSON sizes and selected PostgreSQL `EXPLAIN ANALYZE` and buffer statistics.

For public requests, filters, pagination, homepage previews and bookmarks, use `vendor/bin/phpunit tests/Performance/WorkPerformanceTest.php`. For the private desk, comparison, invitations and selection use `vendor/bin/phpunit tests/Performance/OfferPerformanceTest.php`. Both commands rebuild the disposable test schema. Run them separately, with the test site and workers stopped.

Use `vendor/bin/phpunit tests/Performance/BookingPerformanceTest.php` to measure two tutor calendars, group access, free time, reservation, replacement and expiry at 97, 1,249 and 2,497 sessions. This also rebuilds the isolated test database.

Use `vendor/bin/phpunit tests/Performance/CommunicationPerformanceTest.php` for 400, 2,400 and 12,000 messages across multiple conversations. Run the [real socket and HTTP checks](tests/Browser/messaging.mjs) with the two messaging commands above. The first needs 8087 free. The disabled run uses a narrow viewport, 200% text and HTTP only. Both change disposable fixtures.

## Release limits

Live SMS, device-specific passkeys and remote CI need separate verification. Keep SMS Catcher disabled outside a private loopback environment. Review Composer and npm audit results before deployment. Changes to dependencies require review. Production WebSocket infrastructure needs deployment verification. Lesson delivery and payments remain future work.
