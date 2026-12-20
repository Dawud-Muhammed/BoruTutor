# AI operations

BoruTutor has two independent features. The [assistant](assistant.md) explains the implemented account screens and proposes theme changes. The [translation workflow](localization.md#dynamic-content-translation) translates eligible descriptions in the background. The six interface catalogues, authentication and display settings work with both features disabled.

## Run a local demonstration without credits

Start with the existing [database and development setup](../README.md#start-on-the-configured-omarchy-machine). Set the verified database port in **every** shell. The following commands use the local cluster on 55433. Preserve the application key and check the migration list before applying forward migrations. Stop any listener that uses a different set of AI flags on the same queue before starting the demonstration.

```bash
export DB_PORT=55433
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

## Server configuration and disclosure

[Configuration](../config/ai.php) reads the private environment. Keep secrets out of Vite, client properties, screenshots, traces and source control. Use [the empty example](../.env.example) for variable names. Restart workers and refresh cached configuration after changes. Never dump the AI configuration.

| Value                                                              | Purpose                                                                                                                                                                                                                                                |
| ------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `OPENAI_API_KEY`                                                   | Server-only credential for the intended project.                                                                                                                                                                                                       |
| `OPENAI_MODEL`, `OPENAI_TRANSLATION_MODEL`                         | Choose account-supported Responses models. The translation model defaults to the assistant model. Verify support for the corresponding schemas, tools and streaming.                                                                                   |
| `AI_FAKE`, `AI_DEMO_ENABLED`                                       | Both default to false. Local simulation needs both. The fictional web demo requires loopback and local or testing mode.                                                                                                                                |
| `AI_ASSISTANT_ENABLED`, `AI_TRANSLATION_ENABLED`                   | Independent feature switches, both off by default.                                                                                                                                                                                                     |
| `AI_ASSISTANT_PRIVACY_APPROVED`, `AI_TRANSLATION_PRIVACY_APPROVED` | Separate release gates. Leave each false until the operator has verified the relevant data, age, access and consent requirements.                                                                                                                      |
| `AI_INPUT_USD_PER_MILLION`, `AI_OUTPUT_USD_PER_MILLION`            | Supply conservative positive upper rates covering **both** models in US dollars per million tokens. The zero defaults block external calls. Check [current pricing](https://openai.com/api/pricing/) and any model-specific tiers before setting them. |
| `AI_LIVE_TESTS_ENABLED`, `AI_LIVE_TEST_CENTS`                      | Explicit opt-in for one fictional CLI probe. The default ceiling is 10 US cents. The web features can stay disabled.                                                                                                                                   |

Before external processing, review [OpenAI’s guidance for under-18 users](https://developers.openai.com/api/docs/guides/safety-checks/under-18-api-guidance). Resolve age-appropriate safeguards, consent, moderation, reporting and any required retention arrangements first. Do not submit children's identifying data. Leave external processing off for unresolved audiences. A switch cannot establish consent or compliance. [Local screening](../app/Services/Ai/AiSafety.php) blocks common sensitive patterns and directs users with safety concerns toward a trusted adult or teacher. Pattern matching has false positives and false negatives, especially across languages. It cannot establish a person's age or reliably identify all sensitive information.

The [provider](../app/Services/Ai/OpenAiResponses.php) uses Laravel HTTP with TLS verification, a fixed Responses endpoint and no redirects. It sends `store: false` and no provider conversation ID. BoruTutor keeps encrypted conversation data locally. OpenAI may retain data for other purposes described in its [data controls](https://developers.openai.com/api/docs/guides/your-data). Disabling response storage does not guarantee zero retention. Deleting a local chat removes its messages and tool records. Backups and provider records follow separate retention processes.

## Optional live verification

Use a private local shell with the credential, selected model and pricing configured. Keep web features and demo routes off. The following command **spends credits** if enabled.

```bash
DB_PORT=55433 AI_FAKE=false AI_LIVE_TESTS_ENABLED=true php artisan ai:verify
```

The [probe](../app/Console/Commands/VerifyAi.php) uses a fresh fictional guest in the CLI process. It checks a local denial, real navigation tool selection and a registration link, a contextual Amharic reply, then a structured translation and a second cache read. It removes its fictional source on exit. A script and keyword check only confirms the presence of expected writing and terms. It cannot certify linguistic quality. Review aggregate usage rather than logging provider bodies. Keep live testing off in CI.

## Cost control and failure recovery

[The gateway](../app/Services/Ai/AiGateway.php) bounds the serialized input with UTF-8 byte length and an allowance for framing. This is conservative and can reject long non-Latin conversations earlier than exact tokenization. Default limits are 16,000 input units, 700 output tokens and three tool calls. Tool continuation rounds each count as a provider request. The response stream is screened against the final text before approved chunks are delivered. This trades first-visible-text latency for the ability to withhold unsafe partial output.

[Usage accounting](../app/Services/Ai/UsageLedger.php) holds a PostgreSQL transaction lock only while checking and reserving capacity. The member accounting key is independent of rotating session permissions. Guest budgets are per session. Route throttles and the application cap also constrain new sessions.

| Default daily cap  | Assistant   | Translation |
| ------------------ | ----------- | ----------- |
| Guest requests     | 12          | 36          |
| Member requests    | 50          | 80          |
| Estimated spending | 50 US cents | 50 US cents |

The shared daily ceiling is 500 requests. Days follow the application time zone. Each reservation uses the maximum input and output sizes at the supplied rates. Reported usage replaces the estimate on completion. Unknown usage retains the maximum reservation. A stalled reservation blocks concurrent use for up to two minutes. The ledger estimates cost and cannot enforce actual provider billing if rates change or are set incorrectly. Set a provider project budget and monitor the account independently.

```bash
php artisan ai:usage
php artisan ai:usage --json
php artisan queue:failed
```

- Grouped counts include feature, configured model, result, tokens and cost in millionths of a US dollar. No message bodies or keys are included. A successful provider call may still fail application validation.
- Check feature flags, prices and caps on refusal. The HTTP client retries a short rate-limit rejection once with backoff. It avoids automatic retries after an ambiguous disconnect. Stopping a reply cannot undo costs already incurred.
- Check worker configuration and failed jobs when translations stall. Recheck source access before retrying. The original remains readable on generation failure. See [translation recovery](localization.md#dynamic-content-translation).
- Schedule `php artisan ai:prune` daily. It permanently deletes expired conversations and ledger rows older than 30 days. The default conversation lifetime is 14 days. Limit retention, protect database backups and preserve encryption keys.
- To disable external processing, turn off the applicable feature and privacy switches and restart its workers. Existing sessions, account settings and language choices still work.

## Verification and future features

Run `composer ci:check` with the guarded test database. Build and run the [browser suite](../README.md#browser-regression) separately. Use `bash tests/Browser/run.sh ai` with the existing Playwright path to run the isolated AI checks. The runner supplies empty credentials, simulation and fictional fixtures. The provider tests use Laravel HTTP fakes for Responses envelopes, SSE, incomplete streams, redirects and rate limits.

For every new feature, add six controlled interface catalogues, reuse the [accessibility and theme primitives](accessibility.md), define which content can be translated and which tools can see it, and enforce authenticated ownership in the business Action. Use the media component with caption tracks, transcript and visual descriptions when appropriate. Extend permission, revocation, failure, keyboard and browser tests. Financial and authorization decisions remain outside provider control.
