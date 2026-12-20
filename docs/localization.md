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
5. [HandleInertiaRequests](../app/Http/Middleware/HandleInertiaRequests.php) sends `common` on Welcome and Dashboard, adds `access` on authentication pages and includes `account` for settings. Responses are private and uncached. Laravel resolves missing keys through English. The interface group loader merges missing entries from English on the server. Missing translations fail CI. Error pages work without Vite and can fall back to the status number alone.
6. [LanguageProvider](../resources/js/hooks/use-language.tsx) serializes choices and keeps the latest pending selection. The response contains only the selected interface dictionary. A complete dictionary can be reused in memory while offline and saved on reconnect. Unvisited languages require a connection to the application. Failed saves restore the previous choice. Same-account tabs exchange only interface copy over `BroadcastChannel` when available. Navigation and refresh still work without that API. Account transitions reset the provider and invalidate encrypted Inertia history.

## Add a feature in all six languages

1. **Namespace**. Use one PHP array in each `lang/<code>/<group>.php`. Reuse an existing domain first. For a new backend group extend `Languages::GROUPS`. For a new interface group extend `Languages::UI` and select the appropriate pages in `Languages::messages`.
2. **Keys**. Use stable meaning-based keys and preserve named parameters in all translations. PHP uses dotted group keys. React uses unique flat keys across interface groups. Add help text, field names, empty states, errors, accessible names, titles and notifications in the same change. Reserve `lang/<code>.json` for vendor lookups using full source strings.
3. **Action outcomes**. Use `FieldMessages::failure` for a localized validation exception. Use `FieldMessages::text` for an explicit field failure in a closure, or `FieldMessages::variants` for a one-time status or toast. Keep codes, account identifiers and credentials out of error parameters.
4. **Form Requests**. Use normal Laravel rules and add labels to `validation.attributes`. Check rule names and parameters in [LocalizedValidator](../app/Support/Localization/LocalizedValidator.php), including nested password rules. For a custom rule message record its actual key. Keep the server authoritative. Inertia receives variants for the first visible error per field. [InputError](../resources/js/components/input-error.tsx) keeps the variants with that error while other forms submit.
5. **React**. Run `php artisan translations:check --write` after changing keys, parameter names or registry metadata. [ClientSchema](../app/Support/Localization/ClientSchema.php) generates [localization.json](../resources/js/lib/localization.json) with type information, language metadata, timezone and password limits. Review the generated change. Get `t` and `format` from `useLanguage()`. Use `t('passwordMinimum', { min: minimum })` with the generated minimum. Keep the field identifier on `InputError`.
6. **Notifications**. Add a purpose-specific template to every `sms.php` and test it against the purpose enum. [QueueChallengeSms](../app/Actions/Auth/QueueChallengeSms.php) snapshots the language when the challenge is issued. The encrypted job carries an outbox ID. [SendChallengeSms](../app/Actions/Auth/SendChallengeSms.php) renders with that explicit locale on each attempt. A switch never changes the recipient, code, attempt limits or existing delivery. Follow the [private inbox instructions](sms.md). Google, browser authenticators and the developer inbox own their respective external controls.
7. **Interpolation**. Use named, typed values. React text children and Blade escaped output handle escaping. Use directional isolation for embedded number strings. Keep raw HTML, exception text and submitted secrets out of translations. The SMS sender alone interpolates the original six-digit code into the outgoing template.
8. **Counts**. `t('keyCount', { count: passkeys.length })` selects the one or other branch using `Intl.PluralRules`. Provide two complete phrases separated by a vertical bar with matching placeholders. For server counts use Laravel `trans_choice` and test zero, one and many in the target locale. Laravel has no dedicated Afar plural index, so the Afar passkey label is count-neutral.
9. **Money and dates**. `format.etb(12500)` formats 125 birr from integer santim. The helper preserves the exact decimal string and rejects unsafe or fractional minor units. `format.number`, `format.percent`, `format.date`, `format.time` and `format.relative` are display operations. Pass a ratio to percent and a timezone-bearing ISO timestamp to date and time. Preserve the original currency, units, UTC instant and agreed terms.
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

## Regional support and review

The application displays Gregorian dates in `Africa/Addis_Ababa` and retains UTC storage. A future calendar preference can select a separately verified formatter. Interface language, timezone, calendar and currency have independent meanings. No manual calendar conversion runs.

On this workstation PHP 8.5.13 with ICU 78.3 resolved date and number data for English, Amharic, Oromo, Tigrinya and Somali. Afar resolved to English or POSIX. Chromium 159 reported date, number and relative-time resources for English and Amharic, and plural rules for those two plus Oromo, Tigrinya and Somali. [The regional helpers](../resources/js/lib/translations.ts) probe each API independently. Unsupported date and number formats use numeric British conventions, relative descriptions fall back to the local date, and unsupported plural rules use English categories. The interface copy still uses the selected language. Installed Ethiopic fonts are preferred. Check glyph coverage on target devices.

Keep the brand, Google, protocol identifiers, route names, database values, audit event names, language codes, currency codes and machine-readable status codes stable. Never translate OTPs, passwords, recovery codes, credential identifiers, phone numbers, email addresses, URLs, person names or user-authored originals. Preserve masking and leading zeroes.

## Dynamic content translation

Keep interface text, security messages, financial terms and legal instructions in the six versioned catalogs. Add assistant and translation controls to every `lang/<code>/ai.php`. [Languages](../app/Support/Localization/Languages.php) includes that group when the assistant is enabled, on the demo page and in the full dictionary returned after a language change. All six interface languages work with AI disabled.

### Try the fictional samples

After [local setup](../README.md), run these commands in the same shell. The simulation uses fixed translations and requires no OpenAI key.

```bash
export AI_DEMO_ENABLED=true AI_TRANSLATION_ENABLED=true AI_FAKE=true
php artisan config:clear
php artisan translations:demo
composer dev
```

Open [the translation demo](http://localhost:8013/translation-demo). The seed command creates missing [samples](../app/Services/Translation/FixtureTranslations.php) and preserves existing rows. The page itself only reads them. The demo requires a local or testing environment, an enabled demo flag and a loopback request.

| Sample | Original                 | Select   | Check                                 |
| ------ | ------------------------ | -------- | ------------------------------------- |
| A      | English tutor biography  | Amharic  | Hana and 250 ETB stay intact          |
| B      | Amharic request          | English  | The learner needs help with fractions |
| C      | Afaan Oromoo description | Tigrinya | The group practises reading together  |
| D      | Somali description       | Afar     | The lesson has 3 examples             |

`composer dev` starts a queue listener. For a separate worker, use `php artisan queue:work database --sleep=1` with the same flags. Restart workers after configuration changes. If a passage stays pending, check the worker first. Switch through all six languages, toggle the original and reload. Compare the translation rows in `php artisan ai:usage` before and after reloading. Reusing a completed translation should add no calls.

### Request, permissions and expiry

1. [TranslatableContent](../resources/js/components/shared/translatable-content.tsx) receives an authorized source with `id`, `original`, `language` and `revision`. [The hook](../resources/js/hooks/use-content-translation.ts) requests visible or nearby passages when languages differ. It posts the selected locale to `/translations/{source}` and polls with GET. The server checks the UUID, session scope, active locale and [source policy](../app/Policies/TranslationSourcePolicy.php) on every lookup. Clients cannot supply source text.
2. [ResolveTranslation](../app/Actions/Translation/ResolveTranslation.php) returns matching originals and prefers author or approved text over AI. Only published public sources with explicit external processing permission qualify for generation. A row lock and unique source and target pair prevent duplicate work. The encrypted job goes to the database queue after commit.
3. [TranslateContent](../app/Jobs/TranslateContent.php) checks publication, consent, revision and provider configuration before generation and before saving. The provider call runs outside the transaction. [TranslateText](../app/Services/Translation/TranslateText.php) treats embedded instructions as quoted text, supplies no tools and checks structured output, protected terms, numbers and formatting. A missing source language can resolve to a supported code, `mixed` or `unknown` in the same call. The original stays unchanged.
4. The component labels the translation origin and retains the original during delays or failures. A failed or stalled attempt can be retried explicitly. Pending work becomes stale after three minutes. After three failed attempts, reload after ten minutes to retry. Budget and busy errors have separate per-viewer limits so one reader cannot block another. A change of viewer, language or revision invalidates the displayed result. Access errors hide the passage.
5. Completed variants have no time-based expiry. [The database trigger](../database/migrations/2026_12_19_000009_create_content_translations.php) changes the revision and deletes variants when content, ownership, visibility or consent changes. Source deletion cascades. Assistant conversation retention applies separately.

### Integrate a new field

Only fictional demo and console verification sources are registered. Add a reviewed content type and field, a database reference, authorization rules and a retention policy before integrating a marketplace feature. Record the author's actual language when known. Update the source in the same transaction as edits or moderation. Keep private messages, protected materials and payment decisions outside automatic translation. Render plain text with its language and reuse the [accessibility patterns](accessibility.md).

Extend [the feature tests](../tests/Feature/Translations) and [browser journey](../tests/Browser/translation.mjs) for each integration. Cover simultaneous viewers, edits, revoked access, hostile input, failures and late responses after a language switch.

## Working glossary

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
