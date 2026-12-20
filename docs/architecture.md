# BoruTutor account architecture

BoruTutor keeps one Laravel application, one PostgreSQL database and one session guard. A member keeps the same `users.id` across mobile changes, password resets and legacy enrolment. A verified mobile number and an unsuspended account are required for member access.

The [setup guide](../README.md) covers installation, startup, builds and test commands. The [SMS guide](sms.md) covers local capture, cleanup and worker recovery. The [decision register](decisions.md) maps the business rules to acceptance checks.

## Responsibility boundaries

[Workspace routing and Member eligibility](workspaces.md) build on these controls. [Staff authorization](access-control.md) and [privileged enrollment](privileged-identities.md) cover the additional middleware, administrative operations and review jobs. The account flows below describe Member capabilities. Privileged accounts have narrower settings.

| Component                                                                                      | Responsibility                                                                                                                                                                                                                                                                                             |
| ---------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| [React pages](../resources/js/pages) and [Inertia layouts](../resources/js/app.tsx)            | Render forms, accessibility states and translated feedback. Wayfinder supplies route helpers. The browser can choose one of six languages and display preferences including the calendar. These preferences grant no authority.                                                                            |
| [Web middleware](../bootstrap/app.php)                                                         | After session startup, `ResolveLanguage` selects the locale before validation. CSRF protection remains enabled. `ProtectMemberSession` checks eligibility, session version, intended destinations and protected input fields. `HandleInertiaRequests` shares the locale and a restricted `MemberResource`. |
| [Form Requests](../app/Http/Requests) and [controllers](../app/Http/Controllers)               | Validate input, authorize the caller, invoke the operation and update the session or return an Inertia response. The server selects the account and challenge purpose.                                                                                                                                     |
| [Authentication Actions](../app/Actions/Auth) and [UserPolicy](../app/Policies/UserPolicy.php) | Actions own business changes, transactions and audit events. `manage` requires an eligible actor who owns the target. `User::lockForAccountChange()` checks the current record and version under lock.                                                                                                     |
| [FortifyServiceProvider](../app/Providers/FortifyServiceProvider.php)                          | Connects Fortify to mobile credentials, login limits, second factors and Laravel Passkeys. The application owns registration and recovery. Email verification, email login and token-link reset routes are retired.                                                                                        |
| [SMS contract](../app/Contracts/SmsSender.php)                                                 | A sender receives a delivery UUID, destination and rendered body. It returns `Delivered`, `Failed` or `Uncertain` and must deduplicate the same delivery ID. The adapter has no authority to validate codes or change accounts.                                                                            |

## Shared display and AI services

[Display preferences](accessibility.md) are available to guests and members. The initial HTML applies them before React starts. Use `PATCH /preferences` with the current tab scope to change only the supplied fields. A member write locks the active account. A guest write stays in that session. A theme proposal from the [assistant](assistant.md) invokes this same Action after confirmation.

The [AI provider and accounting](ai.md) are separate from sign-in and validation. Authentication never depends on a model or a queue-based translation. [Dynamic translation](localization.md#dynamic-content-translation) accepts authorized content references only. Its current web demonstration is local and uses fictional examples.

[AiAccess](../app/Services/Ai/AiAccess.php) resolves disabled, test, simulated, verification, developer and future production modes. A CSRF-protected `POST /local-ai` records or revokes the local adult developer decision. The granted session can send questions and explicitly request a missing translation. Queue workers require a matching short-lived grant. The web and CLI paths share the same gateway, prices and atomic reservations. Each provider attempt has its own record. Dispatch never grants permission to write a preference.

## Screen and route map

Page names below are relative to `resources/js/pages` with the `.tsx` suffix omitted. The route sources are [web.php](../routes/web.php), [settings.php](../routes/settings.php) and Fortify with [these enabled features](../config/fortify.php). `php artisan route:list -v` shows the routes and middleware for the active environment.

| Page                        | HTTP methods and paths                                                                                                      | Access and operation                                                                                                                                 |
| --------------------------- | --------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| `welcome`                   | `GET /`                                                                                                                     | Public entry point.                                                                                                                                  |
| `auth/register`             | `GET POST /register`                                                                                                        | Guest registration through `EnrollmentController`.                                                                                                   |
| `auth/legacy`               | `GET POST /enrol-mobile`                                                                                                    | Guest with existing email-only credentials.                                                                                                          |
| `auth/login`                | `GET POST /login`                                                                                                           | Guest password login, optional remember-me or passkey. Also displays reset success.                                                                  |
| Google sign-in              | `POST /auth/google`, `GET /auth/google/callback`, `POST /auth/google/cancel`                                                | Guests start sign-in or cancel a pending signup. The callback also completes member linking.                                                         |
| Google account settings     | `POST DELETE /settings/google`                                                                                              | A recently confirmed member can connect or disconnect Google.                                                                                        |
| `auth/two-factor-challenge` | `GET POST /two-factor-challenge`                                                                                            | Guest with a pending Fortify login. Accepts an authenticator code or a backup code.                                                                  |
| `auth/forgot-password`      | `GET POST /forgot-password`                                                                                                 | Guest recovery request through `RecoveryController`.                                                                                                 |
| `auth/verify-mobile`        | `GET POST /verify-mobile`, `POST /verify-mobile/resend`, `POST /cancel-verification`                                        | `VerificationController` selects the active session flow. Only a replacement requires a signed-in owner. Cancellation can restart the original form. |
| `auth/reset-password`       | `GET POST /reset-password`                                                                                                  | Guest with a restricted reset grant.                                                                                                                 |
| `dashboard`                 | `GET /dashboard`, `POST /logout`                                                                                            | Category-specific dashboard and Fortify sign-out.                                                                                                    |
| `auth/confirm-password`     | `GET POST /user/confirm-password`, `GET /user/confirmed-password-status`                                                    | Member confirmation by password or passkey.                                                                                                          |
| `settings/profile`          | `GET /settings` redirects to `/settings/profile`. `GET PATCH DELETE /settings/profile`, `POST /settings/mobile`             | Owner profile, contact email, deletion and mobile change. Deletion and replacement require the current password.                                     |
| `settings/security`         | `GET /settings/security`, `PUT /settings/password`, `DELETE /settings/sessions`                                             | Recent confirmation protects the page and session revocation. Password changes require the current password.                                         |
| `settings/appearance`       | `GET /settings/appearance`                                                                                                  | Member settings for language, light, dark, system accessibility and the calendar converter.                                                          |
| Profile photo               | `POST` or `DELETE /settings/profile/photo`, `GET /settings/profile/photo/{uuid}`                                            | Edit the signed-in account's current photo or retrieve its private thumbnail.                                                                        |
| `settings/support`          | `GET` or `PATCH /settings/support`                                                                                          | Choose optional practical accommodations.                                                                                                            |
| `notifications`             | `GET /notifications`, `GET /notifications/preview`, `PATCH /notifications/{notification}/read`, `PATCH /notifications/read` | Read the current recipient's history and preview, mark one or all read.                                                                              |

The future public navigation order is **Find a tutor**, **Find work**, **Courses & books**, then **Volunteer**. Publish each link only when the destination works.

Fortify and the SMS package supply additional endpoints used by these screens.

| Purpose                         | Endpoints                                                                                                        | Access                                                                                                |
| ------------------------------- | ---------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| Authenticator setup and removal | `POST DELETE /user/two-factor-authentication`, `POST /user/confirmed-two-factor-authentication`                  | Recently confirmed owner.                                                                             |
| Setup material and backup codes | `GET /user/two-factor-qr-code`, `GET /user/two-factor-secret-key`, `GET POST /user/two-factor-recovery-codes`    | Recently confirmed owner. The POST replaces the backup codes.                                         |
| Passkey login and confirmation  | `GET /passkeys/login/options`, `POST /passkeys/login`, `GET /passkeys/confirm/options`, `POST /passkeys/confirm` | Guests log in. Members confirm their own session.                                                     |
| Passkey management              | `GET /user/passkeys/options`, `POST /user/passkeys`, `DELETE /user/passkeys/{passkey}`                           | Recently confirmed owner. Public `GET /.well-known/passkey-endpoints` advertises the settings URL.    |
| SMS Catcher                     | `GET DELETE /sms-catcher`, `GET /sms-catcher/api/messages`, `GET DELETE /sms-catcher/messages/{id}`              | Opt-in local environment, loopback and separate developer authentication through `ProtectSmsCatcher`. |

## Private photos and notifications

[ProfileImage](../app/Services/Media/ProfileImage.php) checks extension, signature, Fileinfo, dimensions and decoding. [Limits](../config/media.php) bound bytes, dimensions, pixels, changes per minute and pending cleanup. The original stays in PHP temporary storage until request cleanup. Only the re-encoded 256 × 256 JPEG reaches the private Laravel disk. This pipeline does not scan for malware. Future confidential evidence needs its own authorization, encryption and retention rules in the same catalogue. A private account photo never grants publication rights.

[ChangeProfilePhoto](../app/Actions/Media/ChangeProfilePhoto.php) reserves a staged media row before writing. It locks the account and checks current authorization and the expected photo revision again. The second transaction verifies the written size and checksum, retires any previous file, switches the account reference and queues the notification. The uploader owns the photo. A fresh UUID identifies each replacement. Only the active owner can load the current derivative through [MediaPolicy](../app/Policies/MediaPolicy.php). Responses are private and cannot be cached.

Storage survives database rollback. A failed reservation remains eligible for cleanup, and abandoned staging expires after an hour. A queued [PrunePhoto](../app/Jobs/PrunePhoto.php) handles replaced and removed photos. The hourly `media:prune` sweep uses the same checks. Both skip locked, referenced and retained records and accept already missing files. Without a running scheduler, use `php artisan media:prune --dry-run` before manual cleanup. Extend reference checks before attaching media to another record type.

[NotifyPhotoChange](../app/Actions/Notifications/NotifyPhotoChange.php) inserts an encrypted database job into the same PostgreSQL transaction as the change. The worker sees committed jobs only. It locks the recipient and rechecks eligibility before Laravel's database channel writes the notice. A stable UUID derived from account and revision makes retries safe. The notification stores its type and original event time with an empty payload. Labels resolve in the reader's current language. [NotificationInbox](../app/Queries/NotificationInbox.php) supplies a count, four recent items on request and 15 per history page. Later messaging and real-time updates should use this same history.

[ReferenceSeeder](../database/seeders/ReferenceSeeder.php) adds missing codes without rewriting active flags. [ReferenceData](../app/Queries/ReferenceData.php) scopes selection to a group, localizes search and keeps previously selected retired codes visible. Only learning support settings receive the account's encrypted choices. These preferences imply no diagnosis. Teaching language, interface locale, calendar and support remain separate. See [calendar representations](localization.md#ethiopian-and-gregorian-dates).

## Registration trace

1. On `GET /register`, `ProtectMemberSession` creates the session secret before the first submission. [Register](../resources/js/pages/auth/register.tsx) submits the name, mobile number and confirmed password. [CodeRequest](../resources/js/components/auth/code-request.tsx) adds a UUID for the operation and keeps it across transport retries until the input changes.
2. `register.store` accepts `POST /register` under guest and mobile throttling middleware. [MobileRequest](../app/Http/Requests/Auth/MobileRequest.php) checks guest status, normalizes the number and validates the fields. The client cannot assign a privileged category or verification date.
3. `EnrollmentController::store` gives [RegisterMember](../app/Actions/Auth/RegisterMember.php) the validated values and the session secret from `VerificationFlow`. The Action hashes the password. [IssueChallenge](../app/Actions/Auth/IssueChallenge.php) starts a PostgreSQL transaction and claims the operation UUID.
4. The transaction creates or locks the pending user. It writes a registration challenge, an audit event and one encrypted delivery through `QueueChallengeSms`. A rollback removes the writes and cancels the after-commit dispatch. The browser remains a guest.
5. After commit, the database queue receives [DeliverChallengeSms](../app/Jobs/DeliverChallengeSms.php) with an encrypted outbox reference. `SendChallengeSms` locks and rechecks the member, challenge and message. It commits the claim before calling the sender.
6. `SmsCatcherSender` submits `AuthenticationSms` through Laravel notifications. SMS Catcher intercepts `NotificationSending`. `PrivateInbox` records one encrypted local capture per delivery ID. The worker records the outcome with the original request UUID and clears the temporary code.
7. [VerifyMobile](../resources/js/pages/auth/verify-mobile.tsx) submits the six-digit string to `verification.verify`. `ChallengeRequest` validates the format. `VerificationController::verify` gets the challenge ID, purpose and secret from the session.
8. [VerifyMobileNumber](../app/Actions/Auth/VerifyMobileNumber.php) calls `ConsumeChallenge`. In one transaction, it locks the user and challenge, checks the proof and records consumption. `AssignVerifiedMobile` sets `mobile_verified_at`, invalidates obsolete challenges and revokes stale sessions. After commit the controller clears the flow, signs in the member, regenerates the session and redirects to the allowed destination or dashboard.
9. [RegistrationTest](../tests/Feature/Auth/RegistrationTest.php) checks the guest boundary, verified state and replay refusal. [OutboxTest](../tests/Feature/Auth/OutboxTest.php) checks commit and worker behavior. [The browser journey](../tests/Browser/member.mjs) reads the local capture and submits the code in the requesting browser.

## Identity and authentication rules

[MobileNumber](../app/Support/MobileNumber.php) accepts a nine-digit string beginning with `7` or `9`. Supported prefixes are `0`, `251`, `+251`, `00251` or none. Single spaces or hyphens may separate digits in the national number. Storage uses `+251` followed by the nine digits. Login lookup, throttling and challenges use this canonical value. The shared member display reveals only the country code and last four digits.

### Enrolment and replacement

- **Interrupted signup.** After the cooldown, a fresh registration can reclaim an unsuspended, unverified Member signup with no email. It replaces the pending credentials, removes stale authenticators and requires new proof. A verified account cannot enter this path.
- **Legacy enrolment.** `EnrollLegacyMember` and `ProveLegacyIdentity` require the original email and password for an unsuspended account without a mobile number. Exact email spelling takes precedence. A case-insensitive match must be unique. If two-factor authentication is active, the member supplies an authenticator code or a backup code. A backup code replacement commits with issuance. Only successful mobile verification signs the member in. The existing ID, password and passkeys survive. The enrolment path closes when the mobile is set.
- **Mobile change.** `RequestMobileChange` binds the proposed number to the owner and session version. The current identity stays active. `ConfirmMobileChange` rechecks the actor and proof, then `AssignVerifiedMobile` attempts the unique update. A proven owner may displace an abandoned Member signup. Its unverified record loses the pending number and outstanding proofs. A uniqueness conflict rolls back the change.

### Login and account management

`MobileLoginRequest` normalizes the mobile number. `AuthenticateMember` checks the password and eligibility. Fortify holds a password login pending for up to five minutes when a second factor is enabled. `ProtectMemberSession` rechecks the locked member and version before Fortify completes the challenge. A backup code is single-use. SMS verification, password recovery and authenticator backup codes have separate purposes.

[PasswordValidationRules](../app/Concerns/PasswordValidationRules.php) and `AppServiceProvider` require at least eight characters, one uppercase letter, one lowercase letter, a number, punctuation or a symbol, and matching confirmation. Spaces do not satisfy the symbol requirement. The limit is 72 bytes. Production also checks for compromised passwords. Registration, recovery and security settings share a live checklist. The strength estimate uses length and character variety.

[GoogleOAuth](../app/Services/Auth/GoogleOAuth.php) starts an authorization code flow with PKCE and a single-use state bound to the session and current member for ten minutes. The server exchanges the code and obtains the subject from Google's UserInfo endpoint. Only a SHA-256 digest of the subject identifies the account. Tokens are discarded. The application requests `openid profile` and never links by contact email.

An eligible linked member proceeds through the usual second factor when enabled. An unknown subject starts a ten-minute registration window. A session ticket binds the selected identity to mobile verification. The unique link is saved when the signup code is consumed. Existing members can connect Google from Security after recent confirmation. Disconnecting revokes other sessions.

Passkeys support login and recent confirmation against the origin and relying-party host derived from `APP_URL`. The server checks eligibility on passkey login. The security page receives device metadata. The authenticator retains the private key. A virtual authenticator test covers the browser protocol only.

`AppServiceProvider` records the session version on login and clears prior challenges and confirmation state in the session. Intended destinations are limited to the dashboard, profile, security, appearance, learning support and notification history. `RevokeOtherSessions` conditionally increments the current version, rotates the remember token and deletes other database sessions. A stale session fails the next eligibility check.

`UpdateAccountProfile` changes the name and optional contact email, clearing its verification timestamp on change. `ChangePassword` invalidates challenges and revokes other sessions. `DeleteMemberAccount` removes sessions, records deletion and deletes the locked account. The foreign keys below govern related records.

### Password recovery

`RequestPasswordRecovery` gives the same public redirect and masked destination for eligible and unknown numbers. Only eligible accounts receive a message. The verification page withholds delivery status for recovery. `VerifyPasswordRecoveryCode` consumes the proof and stores a grant digest and expiry. The rotated guest session holds the encrypted grant.

`ResetPasswordRequest` requires a pending grant. `ResetPasswordWithMobileCode` rechecks its digest, expiry, purpose, flow and current account under lock. A successful reset replaces the password, clears grants, revokes sessions and rotates remember-me access. It preserves authenticator enrolment and passkeys. The guest session ends and the member signs in again. An expired grant requires a fresh recovery request.

## Proof lifetime and retries

The [mobile settings](../config/mobile.php), [authentication settings](../config/auth.php) and [environment example](../.env.example) define these defaults.

| Setting                 | Default      | Scope                                                                   |
| ----------------------- | ------------ | ----------------------------------------------------------------------- |
| `MOBILE_TTL_MINUTES`    | 10 minutes   | Lifetime of each newly issued code.                                     |
| `MOBILE_MAX_ATTEMPTS`   | 5            | Incorrect guesses per challenge.                                        |
| `MOBILE_RESEND_SECONDS` | 60 seconds   | Minimum wait for a resend or signup reclaim.                            |
| `MOBILE_RESEND_LIMIT`   | 3            | Replacements per flow.                                                  |
| `MOBILE_REQUEST_LIMIT`  | 5 per minute | Issuance per canonical number. Login uses a separate number and IP key. |
| `MOBILE_GRANT_MINUTES`  | 5 minutes    | Single-use password reset grant.                                        |
| `AUTH_PASSWORD_TIMEOUT` | 900 seconds  | Recent confirmation and the mobile change authorization window.         |

Fortify applies a 400 ms minimum to failed password logins to reduce timing differences for unknown members. The login and mobile limiters each cap requests at 30 per IP per minute. Verification and resend share 15 per IP per minute. Legacy enrolment also allows five per lowercased email per minute. Fortify limits second-factor login to five per pending account per minute. The passkey limiter allows 20 per IP per minute. Throttled requests receive HTTP 429.

[ChallengeCommand](../app/Data/ChallengeCommand.php) fingerprints the operation ID, purpose, canonical target, flow digest and operation-specific inputs with a keyed hash. A matching retry returns the original challenge reference or neutral result. A changed fingerprint produces a validation conflict. Retrying issuance never returns a code, grant or session.

`IssueChallenge` uses `random_int` and preserves leading zeroes. [AuthChallenge](../app/Models/AuthChallenge.php) binds the code digest to the member, purpose, flow and destination. `ConsumeChallenge` checks those bindings, the session version, account state, expiry, attempts and consumption under lock. An incorrect guess commits its counter before the validation error reaches the caller. Concurrent valid submissions can produce only one successful consumption.

`ResendChallenge` supersedes the earlier proof. `InvalidateChallenges` clears outstanding grants and suppresses pending deliveries. `CancelChallenge` checks the active flow before invalidation. On expiry or exhaustion, request a replacement within the resend allowance or restart. A lost session requires a fresh flow. For a missing job or interrupted worker, follow [outbox recovery](sms.md#recover-and-clean-up).

## PostgreSQL data dictionary

The diagram shows enforced foreign keys. Database sessions carry an indexed member ID without a foreign key. The application uses UTC. The new tables use Laravel timestamps unless a row below specifies a single event time.

```mermaid
erDiagram
    users ||--o{ passkeys : owns
    users ||--o{ auth_challenges : receives
    users |o--o{ security_events : identifies
    auth_challenges |o--o{ auth_commands : resolves
    auth_challenges ||--o| sms_outbox_messages : generates
```

| Table                 | Keys and values                                                                                                                                                                                                                                                                                      | Constraints and access paths                                                                                                                                                                                                              |
| --------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `users`               | Existing bigint `id`, name, optional unique email, email verification time, password hash, remember token, encrypted two-factor secret and backup codes, confirmation time. Nullable `locale`, `mobile`, `mobile_verified_at`, `suspended_at` and required integer `session_version` initially zero. | `users_mobile_unique` permits multiple nulls. `users_mobile_canonical` enforces the Ethiopian format. `users_verified_mobile_present` requires a number for a verification date. `users_session_version_valid` rejects negative versions. |
| `passkeys`            | Bigint `id`, `user_id`, name, unique `credential_id`, WebAuthn credential JSON and optional last-use time.                                                                                                                                                                                           | Indexed member reference cascades on deletion.                                                                                                                                                                                            |
| `auth_challenges`     | Bigint `id`, `user_id`, session version, purpose, encrypted destination, flow and code digests, attempts, maximum attempts, resends and expiry. Consumption, invalidation, grant digest and grant expiry are nullable.                                                                               | `challenge_user_fk` cascades. `challenge_user_purpose_idx` supports history. `challenge_one_current_per_purpose` permits one non-invalidated unconsumed challenge or outstanding grant per user and purpose.                              |
| `auth_commands`       | UUID primary key `operation_id`, fingerprint, nullable `challenge_id` and `created_at`. A neutral recovery request can have no challenge.                                                                                                                                                            | `command_challenge_fk` cascades. `command_challenge_idx` indexes the reference.                                                                                                                                                           |
| `sms_outbox_messages` | UUID `id`, `challenge_id`, originating `request_id`, locale, status and nullable encrypted code.                                                                                                                                                                                                     | `sms_challenge_fk` cascades. `sms_one_per_challenge` prevents duplicate effects. Partial index `sms_waiting_idx` covers waiting rows by update time.                                                                                      |
| `security_events`     | Bigint `id`, nullable `user_id`, request UUID, event name and timezone-aware `created_at`.                                                                                                                                                                                                           | `security_events_member_fk` sets the member reference to null on deletion. `security_events_request` and `security_events_member_history` support correlation and member history.                                                         |

`challenge_purpose_valid` allows `registration`, `legacy`, `recovery` and `change`. `challenge_counters_valid` bounds attempts and requires nonnegative resends and version. `challenge_grant_valid` permits a grant digest and expiry together only on a consumed, non-invalidated recovery challenge. The partial unique index includes expired rows until invalidation. The Action checks elapsed time.

`sms_payload_lifetime` requires a code while `pending` or `sending`. It requires a null code when `delivered`, `failed`, `uncertain` or `suppressed`. Local capture proves delivery to the developer inbox only. No external SMS sender is configured.

The starter tables `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches` and `failed_jobs` retain their framework roles. The original `password_reset_tokens` table remains unused by mobile recovery.

### Display and AI storage

The next forward migrations after the locale column add the following structures. Table definitions and named checks live in [the migrations](../database/migrations).

| Structure                                             | Data and invariants                                                                                                                                                                                                                   |
| ----------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `users.display_preferences`, `users.display_revision` | Encrypted nullable display values and a nonnegative revision. Defaults work without a backfill.                                                                                                                                       |
| `ai_usage`                                            | Unique hashed operation ID, feature, pseudonymous budget owner, model, result, token counts, estimated cost in millionths of a US dollar and creation time. Indexes support the day and owner windows.                                |
| `assistant_conversations`                             | UUID, permission scope, optional member foreign key, encrypted title and expiry. Guest history stays session-bound.                                                                                                                   |
| `assistant_messages`, `assistant_executions`          | Indexed conversation messages with role, locale, provider origin and encrypted text. Tool records identify the proposed display setting, member display revision, expiry and execution time. Deletion cascades from the conversation. |
| `translation_sources`                                 | UUID, kind, reference, field, nullable actual language, protected terms, original, revision, owner and publication permissions. Original and terms are encrypted.                                                                     |
| `content_translations`                                | A source and revision foreign key, unique source and target, origin, state, encrypted result, provider, model, attempt and failure metadata. An update trigger invalidates cached variants on edits and permission changes.           |

Migrations 000003 through 000009 refuse rollback when the fields or tables they would discard contain saved state. Preserve application keys and use a forward correction for populated databases. Test reversal only on the guarded test database.

### Migration and rollback boundaries

The [migrations](../database/migrations) retain the starter user, cache, queue, passkey and two-factor migrations. The `2026_12_16` series alters `users` first, then creates `auth_challenges`, `auth_commands`, `sms_outbox_messages` and `security_events` in that order. Existing users keep their IDs and credentials. Their mobile fields remain null until proof. No identity backfill runs. The `2026_12_19` migration adds the nullable, unique `users.google_id_hash` with a database check requiring mobile verification. It refuses rollback while any account is linked. The next migration adds a nullable two-character `users.locale` and the named `users_locale_allowed` check. It refuses rollback while saved preferences exist.

The `2026_12_20` migration extends `ai_usage` with mode, redacted request fingerprint, failure category, timing, delta count and cache and reasoning token breakdowns. It adds nullable provider origin to `assistant_messages`. Legacy replies remain readable with an unknown origin and cannot enter a live request. The migration protects populated evidence on rollback.

Before applying migrations, confirm the target database and role, preserve a recoverable backup and inspect `php artisan migrate:status`. Review the forward SQL with `php artisan migrate --pretend`. Apply pending migrations with `php artisan migrate`. Never refresh a populated development database.

Rollback runs in reverse order. The migrations refuse to drop populated security, command, challenge or delivery history. The user alteration refuses reversal if any account lacks email, has a mobile or suspension, or has a positive version. Each migration runs separately, so inspect all tables before a rollback. Prefer a forward correction for populated databases.

## Privacy, errors and verification

[FieldMessages](../app/Support/Localization/FieldMessages.php) records error identifiers with safe numeric parameters and renders the current fields in six languages. Each form keeps its own error translations. [The localization guide](localization.md) covers request ordering, saved preferences, notification delivery, fallback and the translation checker. `POST /language` takes a validated `locale` and obtains the actor from the session. A language change never resubmits the current form.

[SecurityLog](../app/Support/SecurityLog.php) records event names, optional member IDs, request IDs and timestamps. The response header `X-Request-ID` and outbox request UUID allow investigation without message content. `bootstrap/app.php` suppresses sensitive flashed inputs and replaces database exception details with a generic 503 response. Keep debug output disabled outside private development. Protect the application key, session store, backups and local inbox. Never put credentials, codes, grants or session IDs in logs or evidence.

[TestCase](../tests/TestCase.php) checks the isolated PostgreSQL database and role before a refresh. [MobileMigrationTest](../tests/Feature/MobileMigrationTest.php) exercises the legacy upgrade and rollback refusal. [ChallengeTest](../tests/Feature/Auth/ChallengeTest.php) exercises the Actions directly. [ConcurrencyTest](../tests/Feature/Auth/ConcurrencyTest.php) waits for PostgreSQL to report blocking between independent connections. It covers duplicate registration, proof consumption, reset grants and competing mobile changes. The [HTTP tests](../tests/Feature/Auth) cover authorization, redirects, retries and factor preservation. [SmsCatcherTest](../tests/Feature/Auth/SmsCatcherTest.php) checks inbox isolation and duplicate capture.

## Proposed relationships for later phases

Future permissions, member profiles, tutor evidence, volunteer offers and creator records should reference the existing user ID. Mobile verification proves control of a number. Each approval remains a separate decision. Future bookings should identify participants, tutor, payer, approver and consent records explicitly. Funding and settlement records should reference the booking and its agreed terms. The [decision register](decisions.md) defines the authority and financial rules. Marketplace tables, payment services and Reverb broadcasting remain outside Phase 1.
