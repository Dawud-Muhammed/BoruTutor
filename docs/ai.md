# AI operations

BoruTutor has two independent features. The [assistant](assistant.md) explains the implemented account screens and proposes display changes. The [translation workflow](localization.md#dynamic-content-translation) translates eligible descriptions in the background. The six interface catalogues, authentication and display settings work with both features disabled.

## Run a local demonstration without credits

Start with the existing [database and development setup](../README.md#start-on-the-configured-omarchy-machine). Verify the configured development database and role. Use the same private `.env` settings in every shell, including the database port. Preserve the application key and check the migration list before applying forward migrations. Stop any listener that uses a different set of AI flags on the same queue before starting the demonstration.

```bash
export AI_FAKE=true AI_DEMO_ENABLED=true
export AI_ASSISTANT_ENABLED=true AI_TRANSLATION_ENABLED=true
export AI_LIVE_TESTS_ENABLED=false
php artisan migrate:status
php artisan translations:demo
composer dev
```

Use these environment variables for a fresh development session. An existing server does not inherit new shell variables. The development command includes a database queue listener. If running services separately, launch `php artisan serve --port=8013`, `npm run dev` and `php artisan queue:work database --sleep=1 --tries=3` in shells with matching flags. Run `php artisan schedule:work` to exercise daily cleanup. Use the [local SMS procedure](sms.md) for fictional account registration.

- Open [BoruTutor](http://localhost:8013). Look for the chat bubble and the simulation notice. Open it by keyboard, use Shift+Enter for a new line, then Enter to send. Try changing language between chats.
- Type `navigation` to request a list of permitted screens. Sign in and type `dark mode`. The proposal stays pending until you use the confirmation button. A typed “yes” does not save anything. Cancel a second proposal and check that it stays cancelled in history.
- In one chat, ask how to change a password, then ask where to find that setting. Simulation uses fixed language samples. [The evaluation tests](../tests/Feature/Assistant/AssistantEvaluationTest.php) inspect the actual follow-up context and tool inputs. Assess free-form answer quality separately in an approved live environment.
- Try `simulate failure` and retry, then send `slow reply` and stop it. Use the history, deletion and clear controls. Sign out with a second tab open to check that the old tab cannot reload the chat.
- Open [translation examples](http://localhost:8013/translation-demo). Switch through English, Amharic, Afaan Oromoo, Tigrinya, Somali and Afar. Open the original, restore the translation and refresh. Compare `php artisan ai:usage` before and after. Four fictional passages across six languages require at most 20 successful generations for a fresh simulation cache. The remaining four views show originals.
- Close the demonstration processes and shell to discard the temporary flags. Simulation is unavailable in production. Keep live and simulated traffic separate. The demo adapter recognizes only the provided samples and uses fictional token counts.

## Private website translations

An authorized Owner can edit, review and publish manually with AI disabled. The assistant can explain **Public content**, branding, missing and outdated translations, coordinated publication and restoration. Its Owner guide uses procedural instructions. The assistant has no access to private editorial text, uploaded artwork or CMS actions. Public site guidance follows the published language revision.

To try suggestions locally, use the simulation settings above and a current Owner session with two-factor authentication. Confirm your password when prompted.

1. In **Public content**, save `Discover the right tutor.` as the English headline and `Learn with confidence.` as its highlighted phrase. Select both fields and the five other languages. Check the selection and confirm the request. During authorized live development the selected unpublished text can leave the device.
2. Review each suggestion alongside the source and current translation. Repeating the same selection should leave `php artisan ai:usage` unchanged. Accepting one field leaves other suggestions available. A separate publication step makes reviewed text public.
3. Save `Meet your next tutor.` as the new English headline. Only the changed field needs a fresh review. Simulation recognizes these samples and selected built-in passages. Unknown text can fail in simulation. Enter a translation manually or retry just the failed fields after addressing the cause.

The [request](../app/Http/Requests/Content/DraftTranslationRequest.php) identifies saved versions and an allowed list of fields per target language. The server reads the selected English fields and excludes the contact fields and site name. It masks the brand, recognized identifiers, numeric values and up to 12 selected protected terms. Never put private records or credentials in editorial text. Only masked passages, field identifiers, length limits and language instructions go to the translation provider.

The [preparation action](../app/Actions/Translation/PrepareDraftTranslations.php) groups up to eight short fields per target and queues encrypted jobs after commit. Each job checks current authority, expiry, source revision and target field state before the call and before storing the response. Network activity runs outside the transaction. The developer queue also requires active local consent. Production and verification modes cannot send private drafts.

The [worker](../app/Jobs/TranslateDraftFields.php) checks the language and matches results by field name. Invalid mappings fail the batch. A bad placeholder, unsafe text or excessive length fails the affected field. Good results remain private and available for human review. Source text, protected terms and suggestions use encrypted columns. Reuse is scoped to the Owner, mode, model, field, source text, protected terms and target language. A manual edit invalidates the old suggestion ID. Another explicit request can reuse matching text without another provider call.

Refresh the editor to resume review. Unfinished jobs expire after three minutes. Retry failed fields explicitly. After three failed attempts on an unchanged field, wait ten minutes before retrying. Account and application limits still apply. Check the queue, consent and usage report first. [Draft translation tests](../tests/Feature/Translations/DraftTranslationTest.php) use simulated responses and spend no credits.

## Profile assistance

Profile editing, evidence upload, human review and publication work with both AI features off. The optional controls use the existing local provider mode, consent and usage limits. In simulation, try the following with fictional data.

- On [Tutor profile](http://localhost:8013/profile/tutor), enter `i teach mathematics` in the biography. Choose **Polish biography**, remove anything private in the selection box and request a proposal. The assistant receives only that passage, the field type and language instructions. The app rejects additions, removals or changes to the sequence of words and numbers. Edit the result or cancel. Applying a proposal replaces the field in the unsaved draft. Saving, submitting and publishing each require a separate action.
- Ask how to become a tutor or how to correct a rejection. On the verification screen, authorized reviewers can ask for procedural help. The assistant has no tool for reading evidence or deciding an application. Keep documents, contact details, accessibility needs and private review notes out of chat.
- For the simulated public example, use the display name `Hana` and biography `Hana teaches mathematics. A lesson costs 250 ETB.` After human approval and deliberate publication, open the public page, switch to Amharic and request the biography translation. Check that the name and amount survive. Switch between the original and the translated text. Other fictional wording may have no simulated translation.

Visitors request one public headline or biography at a time. The server resolves the current published revision, masks recognized names, institutions, qualification titles and amounts, and queues an encrypted job. Publication and eligibility are checked before sending, after the provider responds and when serving a result. Editing the profile or withdrawing publication removes obsolete translations. Private previews have no translation controls. Run `bash tests/Browser/run.sh profile-ai` with the isolated browser test setup for the simulated workflow.

## Run OpenAI locally

Use this mode only on a private development machine controlled by an adult developer. Use fictional messages. Do not expose port 8013 through a proxy or tunnel. An adult declaration on localhost cannot establish the ages of public users.

Use the dedicated BoruTutor key in the private `.env` only. Leave `OPENAI_TRANSLATION_MODEL` empty to use the assistant model. The local provider rejects an inherited key that differs from this file. [AiPricing](../app/Services/Ai/AiPricing.php) accepts only the reviewed model and standard short-context rates in the following example. Check [GPT-6 Luna](https://developers.openai.com/api/docs/models/gpt-6-luna) and [current prices](https://developers.openai.com/api/docs/pricing) before changing them. Review model capabilities, limits and rates together. A different translation model needs a separate reviewed price schedule.

```dotenv
APP_ENV=local
APP_DEBUG=false
APP_URL=http://localhost:8013
CACHE_STORE=database
SESSION_DRIVER=database
QUEUE_CONNECTION=database
AI_LOCAL_DEVELOPER=true
AI_FAKE=false
AI_ASSISTANT_ENABLED=true
AI_TRANSLATION_ENABLED=true
AI_DEMO_ENABLED=true
AI_LIVE_TESTS_ENABLED=false
AI_LIVE_TEST_CENTS=10
OPENAI_MODEL=gpt-6-luna
AI_INPUT_USD_PER_MILLION=0.10
AI_CACHED_USD_PER_MILLION=0.01
AI_CACHE_WRITE_USD_PER_MILLION=0.125
AI_OUTPUT_USD_PER_MILLION=0.50
AI_MAX_INPUT_TOKENS=16000
AI_MAX_OUTPUT_TOKENS=500
AI_ASSISTANT_DAILY_CENTS=5
AI_TRANSLATION_DAILY_CENTS=2
```

After verifying the database and applying the forward migration, use these commands in the project directory. Skip starting a service that is already running. The compiled assets work without a Vite development server. When developing with Vite, run `npm run dev` in a separate shell instead of serving an old build. Do not put secrets in `VITE_*`.

```bash
unset OPENAI_API_KEY
php artisan config:clear
php artisan migrate:status
php artisan translations:demo
npm run build
php artisan serve --host=127.0.0.1 --port=8013
```

Reuse a running worker if it serves both queues. Otherwise, for this local setup run one worker in a separate terminal. The `default` queue handles account jobs including photo cleanup and notifications. The `ai-developer` queue handles explicit developer requests. Keep server and worker environment settings aligned.

```bash
env -u OPENAI_API_KEY php artisan queue:work database --queue=default,ai-developer --sleep=1 --timeout=65 --tries=3
```

1. Open [localhost:8013](http://localhost:8013). Sign in with a fictional member to test writes. Guests can ask questions.
2. Choose **Enable OpenAI locally**, read the disclosure and accept only if eligible. Check **Live · OpenAI**. This label identifies the selected provider. A reply with its own live label and a new usage entry demonstrates a successful call.
3. Open the chat bubble. Ask “How can I change my password?” then “Where can I find that?” Select **Security** to follow the verified link. Check the account’s password confirmation requirements.
4. Ask “Please switch my website to dark mode.” Check the proposal before choosing **Continue**. Reload and check the theme. Ask for high contrast and choose **Cancel**. Typing “yes” cannot save a setting.
5. Close the panel, select Amharic, reopen **Past chats** and choose the password discussion. Ask “Do I need my current one?” You can also ask for another supported language for one response.
6. Open [Translation examples](http://localhost:8013/translation-demo) with the chat closed. Choose a language other than English. A missing result offers **Translate with OpenAI**. A cache hit shows **Saved translation**. Compare **View original** and **Show translation**. Switch to a language without a saved result to try a new generation. See [the translation workflow](localization.md#try-the-live-example).
7. Open **Accessibility**, select **200%**, enable high contrast and inspect text and controls. Use Tab, Shift+Tab, arrows, Space, Enter and Escape. Check focus when closing dialogs. Follow the [screen-reader procedure](accessibility.md#test-with-a-screen-reader-and-keyboard).
8. Use **Turn off AI** to revoke this session. For all sessions, set `AI_LOCAL_DEVELOPER=false`, `AI_ASSISTANT_ENABLED=false`, `AI_TRANSLATION_ENABLED=false`, `AI_DEMO_ENABLED=false` and `AI_LIVE_TESTS_ENABLED=false`. Stop the dedicated worker and restart the web service after `php artisan config:clear`. A request already sent can still be billed.

## Modes and access

| Mode         | Dispatch rule                                                                                                                                                                 |
| ------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Disabled     | Fresh installs have both features off. A missing key, price mismatch, debug output or cached local configuration blocks live activation.                                      |
| Test         | PHPUnit clears the key. Only an explicit fake can run in testing. HTTP fixtures exercise the transport without network access.                                                |
| Demo         | Local `AI_FAKE=true`, `AI_DEMO_ENABLED=true` and verification off select a labelled simulation. The browser suite supplies an empty key and uses the test database.           |
| Verification | Set `AI_LOCAL_DEVELOPER=true` and `AI_LIVE_TESTS_ENABLED=true` for the web process, CLI probe and `ai-verification` worker. One persistent spending limit covers all of them. |
| Developer    | Turn verification off. Use the separate `ai-developer` queue and configurable daily limits.                                                                                   |
| Production   | External calls remain closed. `AI_ASSISTANT_PRIVACY_APPROVED` and `AI_TRANSLATION_PRIVACY_APPROVED` alone cannot authorize users.                                             |

[Local consent](../app/Services/Ai/AiAccess.php) requires the configured origin, loopback client, no forwarding headers, a database session, a database cache and a CSRF-protected POST. Consent lasts one hour and is specific to the mode, session and viewer. Sign-in and session rotation require a new decision. A queued translation carries an encrypted job with a signed grant valid for at most three minutes. The worker checks the session, grant, model, key, revision and visibility before calling the provider and again before saving. An old worker cannot apply a job from a different mode. Restart workers whenever configuration changes.

Use a [restricted project key](https://help.openai.com/en/articles/9186755-managing-projects-in-the-api-platform) with permission to create responses on `POST /v1/responses` and access to the selected model. No model enumeration, file management, stored-response reads, administrative key, billing or organization-management permission is required. Account access does not establish the exact scope of a key. Keep usage alerts and project spending controls separate.

Laravel sends text, permitted function schemas and selected context over verified TLS. The endpoint is fixed. The client refuses redirects and never falls back to simulation. [Streaming](https://developers.openai.com/api/docs/guides/streaming-responses) delivers provider events to Laravel. The app checks the full answer and tool sequence before emitting approved chunks and a completion event. The UI shows progress while waiting. The browser can receive many chunks in one paint. It announces the completed response once.

[Function calls](https://developers.openai.com/api/docs/guides/function-calling) use strict schemas, ordered response items and matching call IDs. [Structured translations](https://developers.openai.com/api/docs/guides/structured-outputs) undergo separate local checks. Conversation context comes from recent encrypted turns in the same provider mode. The app sends `store:false` and uses no provider conversation ID. App history expires after `AI_RETENTION_DAYS`, 14 by default. Schedule `php artisan ai:prune` daily to delete expired chats and ordinary usage records older than 30 days. Verification records remain to prevent budget resets.

OpenAI’s [data controls](https://developers.openai.com/api/docs/guides/your-data) describe default abuse-monitoring retention of up to 30 days and exceptions. Prompt caching has separate [retention rules](https://developers.openai.com/api/docs/guides/prompt-caching). Keep children’s details, real records, credentials and private links out of these tools. Local filters are incomplete. Review [under-18 safeguards](https://developers.openai.com/api/docs/guides/safety-checks/under-18-api-guidance), consent, age assurance, reporting, moderation and applicable zero-data-retention requirements before considering public use.

## Controlled verification and usage

Run the probe only for deliberate paid verification. It sends one fictional question through the real assistant. Tool rounds may add requests. It refuses simulation and missing or mismatched configuration. A normal developer session does not require the probe.

```bash
env -u OPENAI_API_KEY AI_LIVE_TESTS_ENABLED=true php artisan ai:verify --live
php artisan ai:usage
php artisan ai:usage --verification --json
```

The first usage command groups today's records by mode. The verification report includes all dates. Check changes in counts before and after repeating a translation. Each ledger row represents a provider attempt. Provider success can still be followed by a rejected answer or translation. For failures check the sanitized reason, settings, eligibility and queue state before retrying. A stopped response or an ambiguous disconnect can incur cost. Check history before resending.

[UsageLedger](../app/Services/Ai/UsageLedger.php) serializes reservations with a PostgreSQL transaction lock, releases it before network I/O, and counts outstanding reservations. Each request reserves the entire configured input and output limits. In the example, 16,000 input tokens at the maximum 30-minute write price plus 500 output tokens reserve 2,250 microdollars. A serialized byte bound includes 1,024 units of framing allowance. The app disables paid hosted tools and automatic HTTP retries. A failed attempt without usable token metadata retains its reservation.

Input rates are mutually exclusive for ordinary tokens, cached reads and cache writes. Reasoning tokens already count in output. Each attempt rounds up to one millionth of a US dollar. These figures estimate spending from response usage. Verify invoices separately. A missing cache-write count uses the higher rate for remaining input.

The verification ceiling is the lower of `AI_LIVE_TEST_CENTS` and 10 US cents. It spans actors, features, days, retries and processes on the same development database. Personal developer use has separate limits. Defaults allow 12 assistant and 36 translation attempts per guest, 50 and 80 per member, and 500 across the app per day. The example lowers the daily money limits to 5 and 2 cents. Each tool round consumes another attempt.

| Reason                                             | Recovery                                                                       |
| -------------------------------------------------- | ------------------------------------------------------------------------------ |
| `credentials`, `permission`, `model`               | Check the dedicated key, Responses permission and model access respectively.   |
| `credits`, `rate`, `limit`                         | Check account credits, provider throttling or local caps respectively.         |
| `parameters`, `invalid`, `unsafe`                  | Review the request schema or rejection checks without logging the raw message. |
| `timeout`, `network`, `interrupted`, `unavailable` | Check the connection and history. Retry deliberately after recovery.           |

Keep [database tests and browser rebuilds](../README.md#browser-regression) sequential. The regression suite uses fake providers. Recheck display preferences, authentication, eligibility, revocation and the [six catalogues](localization.md) when extending a tool.
