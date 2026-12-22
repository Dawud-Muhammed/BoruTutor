# BoruTutor localization

Choose the globe in the header, mobile menu or Appearance settings. Use Tab, Enter, the arrow keys and Escape with a keyboard. Forms keep their inputs, focus returns to the control and a polite live region announces the saved choice. The interface language never changes an account's permissions, the language of a user submission, an amount or a timestamp.

| Code | Selector     | English name | Region |
| ---- | ------------ | ------------ | ------ |
| en   | English      | English      | en-ET  |
| am   | አማርኛ         | Amharic      | am-ET  |
| om   | Afaan Oromoo | Afaan Oromo  | om-ET  |
| ti   | ትግርኛ         | Tigrinya     | ti-ET  |
| so   | Soomaali     | Somali       | so-ET  |
| aa   | Qafar af     | Afar         | aa-ET  |

All six read left to right. [Languages](../app/Support/Localization/Languages.php) owns the allowlist, native labels, regional tags, direction, interface groups and English fallback. Keep the database constraint aligned through a new migration if the approved set changes.

## Follow a language choice

1. A deliberate selection sends one same-origin, CSRF-protected `POST /language` with a two-letter `locale`. [LanguageRequest](../app/Http/Requests/Preferences/LanguageRequest.php) rejects malformed codes and account selectors. The tab sends its original account context as a precondition. A mismatch yields 409. Only the current session can identify the actor.
2. [UpdateLanguagePreference](../app/Actions/Preferences/UpdateLanguagePreference.php) remembers a guest choice in the session and a one-year, HTTP-only, SameSite Lax cookie. The cookie contains an allowlisted language and has no authorization role. A signed-in change checks ownership and eligibility, locks the current record and writes only a changed preference. `users.locale` is nullable. Existing accounts need no backfill.
3. At login the application consumes an explicit guest selection once, including after a second factor or a Google redirect. Otherwise it honors the stored member preference. A browser default or old cookie cannot change a member record. Logout refreshes the language cookie and discards the authenticated session.
4. [ResolveLanguage](../app/Http/Middleware/ResolveLanguage.php) runs after session startup and before member checks, authorization, validation and Inertia sharing. Outside an explicit change, resolution is saved account, guest session, valid cookie, highest supported nonzero `Accept-Language` preference, then English. Regional browser tags map to their base language. Early error pages use the cookie and browser because a session may be unavailable. The middleware restores the prior application locale in `finally`.
5. [HandleInertiaRequests](../app/Http/Middleware/HandleInertiaRequests.php) sends `common`, `site` and `support` for public pages, adds `access` on authentication pages and includes `account` for settings. Owners receive `publishing` and `commission` for their workspace. Signed-in pages include `workspace`. Dashboards and operational pages include `governance`. Invitations and security settings use `privilege`. Permission labels, audit actions and reasons use deterministic keys. Staff names, role names and descriptions remain as entered. Responses are private and uncached. Laravel resolves missing keys through English. The interface group loader merges missing entries from English on the server. Missing translations fail CI. Error pages work without Vite and can fall back to the status number alone.
6. [LanguageProvider](../resources/js/hooks/use-language.tsx) serializes choices and keeps the latest pending selection. The response includes the interface dictionary and the approved site name, language and logo description when available. A complete dictionary can be reused in memory while offline and saved on reconnect. Unvisited languages require a connection to the application. Failed saves restore the previous choice. Same-account tabs share this selection over `BroadcastChannel` when available. Navigation and refresh still work without that API. Account transitions reset the provider and invalidate encrypted Inertia history.

## Add a feature in all six languages

1. **Namespace**. Use one PHP array in each `lang/<code>/<group>.php`. Reuse an existing domain first. For a new backend group extend `Languages::GROUPS`. For a new interface group extend `Languages::UI` and select the appropriate pages in `Languages::messages`.
2. **Keys**. Use stable meaning-based keys and preserve named parameters in all translations. PHP uses dotted group keys. React uses unique flat keys across interface groups. Add help text, field names, empty states, errors, accessible names, titles and notifications in the same change. Reserve `lang/<code>.json` for vendor lookups using full source strings.
3. **Action outcomes**. Use `FieldMessages::failure` for a localized validation exception. Use `FieldMessages::text` for an explicit field failure in a closure, or `FieldMessages::variants` for a one-time status or toast. Keep codes, account identifiers and credentials out of error parameters.
4. **Form Requests**. Use normal Laravel rules and add labels to `validation.attributes`. Check rule names and parameters in [LocalizedValidator](../app/Support/Localization/LocalizedValidator.php), including nested password rules. For a custom rule message record its actual key. Keep the server authoritative. Inertia receives variants for the first visible error per field. [InputError](../resources/js/components/input-error.tsx) keeps the variants with that error while other forms submit.
5. **React**. Run `php artisan translations:check --write` after changing keys, parameter names or registry metadata. [ClientSchema](../app/Support/Localization/ClientSchema.php) generates [localization.json](../resources/js/lib/localization.json) with type information, language metadata, timezone and password limits. Review the generated change. Get `t` and `format` from `useLanguage()`. Use `t('passwordMinimum', { min: minimum })` with the generated minimum. Keep the field identifier on `InputError`.
6. **Notifications**. Add a purpose-specific template to every `sms.php` and test it against the purpose enum. [QueueChallengeSms](../app/Actions/Auth/QueueChallengeSms.php) snapshots the language when the challenge is issued. The encrypted job carries an outbox ID. [SendChallengeSms](../app/Actions/Auth/SendChallengeSms.php) renders with that explicit locale on each attempt. A switch never changes the recipient, code, attempt limits or existing delivery. Follow the [private inbox instructions](sms.md). Google, browser authenticators and the developer inbox own their respective external controls.
7. **Interpolation**. Use named, typed values. React text children and Blade escaped output handle escaping. Use directional isolation for embedded number strings. Keep raw HTML, exception text and submitted secrets out of translations. The SMS sender alone interpolates the original six-digit code into the outgoing template.
8. **Counts**. `t('keyCount', { count: passkeys.length })` selects the one or other branch using `Intl.PluralRules`. Provide two complete phrases separated by a vertical bar with matching placeholders. For server counts use Laravel `trans_choice` and test zero, one and many in the target locale. Laravel has no dedicated Afar plural index, so the Afar passkey label is count-neutral.
9. **Money and dates**. `format.etb(12500)` formats 125 birr from integer santim. The helper preserves the exact decimal string and rejects unsafe or fractional minor units. Pass a ratio to `format.percent`. Use [Timestamp](../resources/js/components/shared/timestamp.tsx) for a saved instant. It applies the user's chosen calendar and interface language. Preserve the original currency, units, UTC instant and agreed terms.
10. **Validation tests**. Extend [the localization tests](../tests/Feature/Localization) with the shared locale provider. Assert the response text, current account, session and absence of secrets. Cover failure, recovery and a switch while errors remain visible. Include a queue test for a new message.
11. **Browser verification**. Extend [the Playwright journeys](../tests/Browser/localization.mjs). Compare against the expected language files, exercise keyboard and screen-reader labels, narrow layouts, zoom, both themes, offline behavior and simultaneous sessions. Use fictional identities. Never save an unmasked credential or OTP. Run the [guarded browser suite](../README.md#browser-regression) separately from PHPUnit.
12. **Completeness**. Run `php artisan translations:check`, `npm run types:check` and `composer ci:check`. The command detects structural drift, duplicates, invalid syntax, empty text, parameter and plural mismatches, suspicious English copies and stale generated metadata. It checks literal PHP and Blade references and all SMS purposes. Dynamic expressions also need behavior tests. Generated TypeScript keys check React calls. CI invokes the command and the existing suites.

### Example from mobile verification

[ResendChallenge](../app/Actions/Auth/ResendChallenge.php) enforces a server deadline. Its denial uses the same numeric wait in all languages.

```php
throw FieldMessages::failure('code', 'mobile.cooldown', [
    'seconds' => ceil(now()->diffInSeconds($availableAt)),
]);
```

The `mobile.cooldown` entry in each catalog contains `:seconds`. Switching language changes the displayed explanation without another request for a code. The React countdown uses `t('resendWait', { time })`. The server still enforces the deadline.

## Ethiopian and Gregorian dates

Open **Settings → Appearance → Calendars**. Choose **Ethiopian** and enter year 2015, month 13 and day 6. The equivalent date is 11 September 2023. Change the year to 2016. Pagumen has only five days that year. The error links back to the day field. Change the language to see the same error in the new language. Choose day 5, then switch to **Gregorian**. The form now shows 10 September 2024.

The preview stays on the page. Only the calendar choice is saved. It uses the existing encrypted [display preferences](accessibility.md#appearance-and-privacy) and `PATCH /preferences`. Guests can choose a calendar in the Accessibility dialog for their current session. Signing in loads the account's choice. Older accounts default to Gregorian. Language changes and resets of reading controls leave the calendar alone.

[Calendar conversion](../resources/js/lib/calendar.ts) counts civil days from Meskerem 1 of 2016. The four Ethiopian years starting there contain 365, 365, 365 and 366 days. Gregorian conversion uses UTC day arithmetic. Both years must fit between 1 and 9999. [The date input](../resources/js/components/shared/calendar-preference.tsx) keeps the entered calendar and value while it derives the other display. The six catalogues supply names for all months.

- For a date without a time, use a Gregorian `YYYY-MM-DD` value. `convertDate` returns the canonical date in `iso` and retains the original calendar and fields in `entered`. An invalid date returns `null`. Preserve the original input alongside the canonical date when the agreement requires it.
- For an instant, preserve the UTC timestamp and the agreed IANA time zone. Use `calendarInZone(zone)` to resolve the civil day at that location. The application uses `Africa/Addis_Ababa` for local displays. A calendar switch never changes the instant.

In [My bookings](workspaces.md#my-bookings), changing calendars keeps the selected date. The month view uses the boundaries of the chosen calendar, including Pagumen. Weeks start on Monday. A schedule proposal sends the equivalent Gregorian date and local 24-hour time to Laravel for validation. The server derives the duration from the agreed lesson.

The six `bookings.php` catalogues cover controls, states and validation messages. Booking notifications use `notifications.php`. A language switch changes the labels while keeping the selected dates, amounts and entered reasons. Private schedules and reasons stay outside automatic translation. [Browser checks](../tests/Browser/booking-support.mjs) compare the same timestamps and santim amounts across languages and calendars. Booking, expiry and cancellation wording still needs fluent-speaker review.

Run `node --test tests/Unit/calendar.test.mjs` to compare both directions with ICU across the 400 Gregorian years from 1800 through 2199. The checks include the Ethiopian News Agency's statements for [New Year 2016](https://www.ena.et/web/eng/w/eng_3328038) and [New Year 2017](https://www.ena.et/web/ara/w/ara_5140840). Afar Gregorian month names follow [Unicode CLDR](https://unicode.org/cldr/charts/43/delta/aa.html). Somali and Afar spellings of Ethiopian month names need native review.

## Messages and notifications

Use `communication.php` for conversation controls and errors, and `notifications.php` for the inbox and preferences. The assistant renders `msgHelp` and `msgRefuse` on the server. Both stay outside the language switch response. Switching languages preserves the draft and updates validation feedback. Names and message bodies stay in their original form. Private text and files remain outside automatic translation.

The [message history](../resources/js/components/messages/history.tsx) groups UTC timestamps by local day in `Africa/Addis_Ababa`. Switching calendars changes the day labels. [Unit checks](../tests/Unit/messages.test.mjs) cover midnight at Ethiopian New Year. [Browser checks](../tests/Browser/message-display.mjs) compare the same draft, timestamps and messages across six languages and both calendars. The new wording still needs fluent-speaker review.

## Regional support and review

On this workstation PHP 8.5.13 with ICU 78.3 resolved date and number data for English, Amharic, Oromo, Tigrinya and Somali. Afar resolved to English or POSIX. Chromium 159 reported date, number and relative-time resources for English and Amharic, and plural rules for those two plus Oromo, Tigrinya and Somali. [The regional helpers](../resources/js/lib/translations.ts) probe each API independently. Unsupported time and number formats use numeric British conventions, relative descriptions fall back to the local date, and unsupported plural rules use English categories. The interface copy still uses the selected language. Installed Ethiopic fonts are preferred. Check glyph coverage on target devices.

Keep the brand, Google, protocol identifiers, route names, database values, audit event names, language codes, currency codes and machine-readable status codes stable. Never translate OTPs, passwords, recovery codes, credential identifiers, phone numbers, email addresses, URLs, person names or user-authored originals. Preserve masking and leading zeroes.

## Published translations

Use **Public content** in the Owner workspace to edit a selected language. The release includes the language’s public copy and popular subject codes. Drafts, previews and old releases never supply the public dictionary. [PublishedContent](../app/Queries/PublishedContent.php) prefers the latest published version in the requested language, then published English, then the bundled English release. The application tracks the effective passage language separately from the interface. Interface controls still use the static catalogues. [PublicContentSeeder](../database/seeders/PublicContentSeeder.php) initializes only languages with no existing revision.

### Edit and review across languages

The `publishing`, `cms` and `branding` catalogues supply the editor controls in all six interface languages. The public text has its own version history. For example, an Owner can switch the dashboard to Amharic, edit an English headline and review Somali wording without changing a visitor's language or a tutor's teaching languages.

| Choice             | What it controls                                                                 |
| ------------------ | -------------------------------------------------------------------------------- |
| Interface language | Menus, buttons, dates, errors and status announcements                           |
| Editing language   | The language edition being saved in **Public content**                           |
| Source language    | The latest saved English wording for each field in **Translations**              |
| Target language    | The edition receiving a review or suggestion, chosen independently of the editor |
| Published language | The approved text actually displayed, including any fallback to English          |
| Teaching languages | The languages a tutor lists on their profile                                     |

1. Save the English changes. [SiteFields](../app/Support/Content/SiteFields.php) defines the translatable fields and length limits. Enter the name, email and phone directly. Images are shared across languages. Write descriptions of meaningful images in each language and leave decorative image descriptions empty.
2. Expand **Translations** and choose a target. **Changed fields** includes missing and outdated wording. A missing translation has an English value and an empty target. [FieldReviews](../app/Support/Content/FieldReviews.php) compares each English field with the source fingerprint from the last review. Editing one headline or replacing artwork leaves unrelated reviews intact.
3. Use **Compare and review** to compare saved English, live wording, any private draft and the proposed text. Manual review works with AI off. **Apply to private draft** marks machine wording as needing review. Correct it and choose **Save reviewed wording**, or explicitly **Keep and mark reviewed**. Check the meaning, names, numbers and appropriate tone for the audience before approving.
4. Preview each selected edition. **Publish selected languages** checks the exact saved versions, required fields and reviews. The [group release](../app/Actions/Content/PublishContentRelease.php) commits the selected languages and any included branding in one transaction. Unselected languages retain their public wording and may fall behind. An independent release may explicitly retain unchanged older public wording. Missing translations and unreviewed machine drafts still block release.
5. Compare the previous and current versions before restoring. **Restore previous group** replaces the listed drafts and requires the original group to remain current. Check the public pages and field status again after restoration.

For optional generation, follow the [private draft demonstration](ai.md#private-website-translations). `POST /owner/content/translations` takes the selected fields for each target, the saved versions, explicit confirmation and optional protected terms. Only the Owner can see the resulting suggestions. The worker checks the current permissions and saved content before sending and before saving. No draft is added to the public assistant or translation examples.

### Suggestions from published English

The Owner can select any target language other than English, then expand **Translation suggestion**. Review the published English introduction, About us or public help before requesting a suggestion. Review the result and copy suitable text into the draft. Save, preview and publish through the ordinary editor. Suggestions never edit or publish the draft.

The control requires a local loopback connection and enabled simulation or consenting adult developer mode. Only use fictional information for local OpenAI testing. Use the existing queue worker. The simulation recognizes the three bundled English passages. A custom passage without a fixture can fail safely. A live request may incur a charge. The control stays off in production and the separate live verification mode.

`GET /owner/content/translation` reads a published source and any eligible cached translation. `POST` accepts only a field, target locale, current English edition and optional retry flag. Each request requires the current Owner session, recent confirmation and AI scope. [PublishedPassage](../app/Services/Translation/PublishedPassage.php) binds the source revision to the published text and protected terms. An unrelated publication can reuse the same variant. A changed source has a distinct cache identity. Workers compare the original and current eligibility before dispatch and before storage. Older variants remain separate. The general demo endpoint excludes these sources.

## Dynamic content translation

Keep interface text, security messages, financial terms and legal instructions in the six versioned catalogs. Add assistant and translation controls to every `lang/<code>/ai.php`. [Languages](../app/Support/Localization/Languages.php) includes that group when assistant or translation support is enabled, on the demo page and in the full dictionary returned after a language change. All six interface languages work with AI disabled.

[ProtectedText](../app/Services/Translation/ProtectedText.php) replaces each live protected term and number with a distinct marker. The result must contain each marker once. Laravel restores the original values and checks names, amounts, mathematical operators and line breaks before storage. The first rejection leaves the original readable and requires an explicit retry. Interface catalogues stay local.

### Try the live example

Use [local developer mode](ai.md) with the database queue and an adult developer session. Keep `AI_LIVE_TESTS_ENABLED=false` for personal use. A new translation can spend API credits. Use the supplied fictional text.

1. Run `php artisan translations:demo` in the same environment as the website. The command creates one English sample if missing. It preserves existing rows and makes no provider requests.
2. If both queues are stopped, start `php artisan queue:work database --queue=default,ai-developer --sleep=1 --timeout=65` in a separate terminal. Controlled verification uses `ai-verification` and its shared spending limit.
3. Open [the translation demo](http://localhost:8013/translation-demo) and activate local AI. Keep the assistant closed. Check the source in English, then select **አማርኛ**. The page checks for a saved translation.
4. On a cache miss, choose **Translate with OpenAI** in the selected language. Read the original while the job runs. Check the result for Bahir Dar, grades 9 and 10, 5 years, 350 ETB per hour and `2x + 3 = 9`.
5. Choose **View original**, then **Show translation**. Each passage carries its own language. The labels distinguish OpenAI, simulated, author and reviewed text.
6. Compare `php artisan ai:usage` before and after a reload. A cache hit shows **Saved translation** and adds no provider call. If the Amharic version already exists, choose another supported language for a new example. Keep existing variants intact.

The [fixture](../app/Services/Translation/FixtureTranslations.php) has its own source identity. The [policy](../app/Policies/TranslationSourcePolicy.php) checks the exact original, protected terms, language, field and publication permissions. An edited or withdrawn live example stays unavailable. The seed command leaves the changed record in place. The application never sends a member record or arbitrary demo text to OpenAI through this route.

### Try four simulated examples

After [local setup](../README.md), start a separate simulation session with these flags. The simulation uses fixed translations.

```bash
export AI_DEMO_ENABLED=true AI_TRANSLATION_ENABLED=true AI_FAKE=true AI_LIVE_TESTS_ENABLED=false
php artisan config:clear
php artisan translations:demo
composer dev
```

Open [the translation demo](http://localhost:8013/translation-demo). The demo requires a local or testing environment, an enabled demo flag and a loopback request.

| Sample | Original                 | Select   | Check                                 |
| ------ | ------------------------ | -------- | ------------------------------------- |
| A      | English tutor biography  | Amharic  | Hana and 250 ETB stay intact          |
| B      | Amharic request          | English  | The learner needs help with fractions |
| C      | Afaan Oromoo description | Tigrinya | The group practises reading together  |
| D      | Somali description       | Afar     | The lesson has 3 examples             |

`composer dev` starts a queue listener. A separate worker can use `php artisan queue:work database --sleep=1` with the same flags. Restart workers after configuration changes. Simulated translations start automatically when visible passages differ from the selected language. Switch through all six languages and reload. The simulation has a separate set of sources. Neither provider can read the other provider's samples or silently replace its cached results.

### Request, permissions and expiry

1. [TranslatableContent](../resources/js/components/shared/translatable-content.tsx) receives an authorized source with its ID, original, language and revision. [The hook](../resources/js/hooks/use-content-translation.ts) checks visible or nearby passages. Live reads and polling use GET. A deliberate request posts the locale and revision to `/translations/{source}`. The server checks the session scope, active language and source policy. Clients cannot supply text.
2. [ResolveTranslation](../app/Actions/Translation/ResolveTranslation.php) returns matching originals and prefers author or approved text. Row locks and a unique source and target pair prevent duplicate jobs. The encrypted job enters the database queue after commit.
3. [TranslateContent](../app/Jobs/TranslateContent.php) checks publication, consent, revision, provider and model before generation and before saving. It verifies a short-lived [session grant](../app/Services/Ai/AiAccess.php) for live work. The provider call runs outside the transaction.
4. [TranslateText](../app/Services/Translation/TranslateText.php) treats commands in the text as quoted data and offers no tools. It checks the structured result, language code, writing system, protected terms, numbers and line breaks. The original stays unchanged. These checks cannot certify fluency or factual equivalence.
5. The component keeps the original readable during delays and failures. An access error hides the passage. A new viewer, language, provider mode or revision discards the previous result. The browser aborts stale requests and refuses a mismatched response.
6. If a passage stays pending, check the worker first. A pending job becomes stale after three minutes. Retry an interrupted attempt explicitly. After three failures, reload after ten minutes to retry. Budget and busy failures have separate per-viewer limits.
7. Completed variants have no time-based expiry. [The database trigger](../database/migrations/2026_12_19_000009_create_content_translations.php) replaces the revision and deletes variants on edits, ownership changes, moderation or consent changes. Source deletion cascades. Assistant conversation retention applies separately.

### Integrate a new field

Registered sources cover fictional examples, eligible published tutor biographies and headlines, the three published website passages and explicitly selected private editorial fields. Keep public and private access rules separate. Add a reviewed content type and field, a database reference, authorization rules and a retention policy before integrating a marketplace feature. Record the author's actual language when known. Update the source in the same transaction as edits or moderation. Keep private messages, protected materials and payment decisions outside automatic translation. Render plain text with its language and reuse the [accessibility patterns](accessibility.md).

Extend [the feature tests](../tests/Feature/Translations) and [browser journey](../tests/Browser/translation.mjs) for each integration. Cover simultaneous viewers, edits, revoked access, hostile input, failures and late responses after a language switch.

## Working glossary

The six bundled public releases are starting translations. Fluent human review of the new branding, review, publication, restoration and assistant instructions is still pending. Check the distinction between keeping a translation, applying an AI draft and publishing a release in each language. Before public launch, ask fluent speakers to review Afar terminology for lesson proposals, guardian participation and payment approval, and Tigrinya terms for rounding to santim and reporting disputes. Record reviewed public edits through the language-specific Owner history.

These terms guide future copy. They create no new marketplace roles or actions. Technical tests measure coverage and behavior. Native-speaker review would help refine Afar, security guidance and payment terminology.

| English       | አማርኛ        | Afaan Oromoo                    | ትግርኛ           | Soomaali                | Qafar af               |
| ------------- | ----------- | ------------------------------- | -------------- | ----------------------- | ---------------------- |
| Tutor         | የግል አስተማሪ   | Barsiisaa dhuunfaa              | መምህር ውልቂ ትምህርቲ | Macallin gaar ah        | Baxsa le barseyna      |
| Student       | ተማሪ         | Barataa                         | ተምሃራይ          | Arday                   | Barteyna               |
| Guardian      | አሳዳጊ        | Guddisaa                        | ኣላዪ            | Masuulka ardayga        | Xaylo dacrisa num      |
| Member        | አባል         | Miseensa                        | ኣባል            | Xubin                   | Adoyta                 |
| Group leader  | የቡድን መሪ     | Hogganaa garee                  | መራሒ ጉጅለ        | Hoggaamiyaha kooxda     | Koboxih miraaca        |
| Verification  | ማረጋገጫ       | Mirkaneessa                     | ምርግጋጽ          | Xaqiijin                | Diggoysa               |
| Mobile number | የሞባይል ቁጥር   | Lakkoofsa moobaayilaa           | ቁጽሪ ሞባይል       | Lambarka moobilka       | Mobayil loowo          |
| Password      | የይለፍ ቃል     | Jecha darbii                    | መሕለፊ ቃል        | Erayga sirta ah         | Sirri qangara          |
| Passkey       | የይለፍ ቁልፍ    | Furtuu seensaa                  | መእተዊ ቁልፊ       | Furaha gelitaanka       | Culmah miftaac         |
| Recovery code | የመልሶ ማግኛ ኮድ | Koodii deebisanii ittiin seenan | መመለሲ ኮድ        | Koodhka soo celinta     | Cisaab gacisah kood    |
| Backup code   | የመጠባበቂያ ኮድ  | Koodii wabii                    | መጠባበቒ ኮድ       | Koodhka kaydka ah       | Dacayri kood           |
| Booking       | ቀጠሮ መያዝ     | Qabannaa yeroo                  | ቆጸራ            | Boos qabsasho           | Waqdi xayyo            |
| Proposal      | የቀረበ ሐሳብ    | Yaada dhihaate                  | እማመ            | Soo jeedin              | Xayyowta mabla         |
| Agreement     | ስምምነት       | Waliigaltee                     | ስምምዕ           | Heshiis                 | Sittin gey             |
| Volunteer     | በጎ ፈቃደኛ     | Tola ooltuu                     | ወለንተኛ          | Mutadawac               | Isih faxak taamita num |
| Course        | ኮርስ         | Koorsii                         | ኮርስ            | Koorso                  | Kooris                 |
| Book          | መጽሐፍ        | Kitaaba                         | መጽሓፍ           | Buug                    | Kitaab                 |
| Payment       | ክፍያ         | Kaffaltii                       | ክፍሊት           | Lacag bixin             | Mekla                  |
| Refund        | ተመላሽ ገንዘብ   | Deebii maallaqaa                | ምምላስ ገንዘብ      | Lacag celin             | Maal gacsa             |
| Dispute       | ክርክር        | Waldhabdee                      | ክርክር           | Muran                   | Sittin gey way         |
| Approval      | ማጽደቅ        | Raggaasisa                      | ምጽዳቕ           | Ansixin                 | Ogol                   |
| Account       | መለያ         | Herrega                         | መለለዪ           | Akoon                   | Cisaab                 |
| Accessibility | ተደራሽነት      | Qaqqabummaa                     | ተበጻሕነት         | Helitaan loo dhan yahay | Inkih tantifiqem       |
| Notification  | ማሳወቂያ       | Beeksisa                        | መፍለጢ           | Ogeysiis                | Kassiisi               |
