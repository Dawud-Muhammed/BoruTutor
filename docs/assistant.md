# BoruTutor assistant

The assistant explains available account features, quotes published site information and links to authorized screens. An eligible signed-in user can request one display change and confirm it with a separate button. Only an adult developer using fictional information should enable local OpenAI access.

A reply uses the current interface language by default. A request such as "Answer in Somali" applies to that turn. It leaves the account language unchanged. Published passages use the interface language or the indicated English fallback. For generated answers the model marks a language override with a two-letter code. The server strips the marker, checks the code against the six supported languages, and stores the reply language. It requires Ethiopic text for Amharic and Tigrinya. This check cannot establish fluency or identify every wrong-language answer.

See the [AI operations guide](ai.md) for provider configuration, privacy controls, budgets, monitoring, and live verification. The [account architecture](architecture.md) describes the application operations that the assistant can explain.

## Capabilities and limits

[AssistantKnowledge](../app/Services/Assistant/AssistantKnowledge.php) contains the versioned account guide. It covers registration, mobile verification and replacement, password recovery, Google, two-factor authentication, passkeys, language, and display settings. Agreement questions have a separate local handler. Booking and payment remain unavailable.

The server selects the viewer type, language, Google availability, and page purpose. A browser path is a hint. Only known paths for that viewer map to a page purpose. An unknown path becomes general help. The assistant cannot inspect form fields, errors, documents, records, or the screen.

The model can request only three tools. [AssistantTools](../app/Services/Assistant/AssistantTools.php) defines their schemas and checks every call again in PHP.

| Tool                 | Who can use it       | Accepted input                                                                                  | Result                                                                        |
| -------------------- | -------------------- | ----------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| `help`               | All eligible viewers | One authorized account, site or Owner topic                                                     | An account guide, published passage or Owner instructions.                    |
| `navigation`         | All eligible viewers | Empty object                                                                                    | Authorized links with translated labels. The destination still checks access. |
| `prepare_appearance` | Signed-in viewers    | One `appearance` from [DisplayProposal::OPTIONS](../app/Services/Assistant/DisplayProposal.php) | A display proposal for separate confirmation.                                 |

Guest links cover sign-in, registration, password recovery, and mobile enrollment. Member links cover the dashboard, profile, security, appearance, notifications and learning support. Help explains cropping and replacing a private photo, choosing a calendar, reading notifications and changing support preferences. The server sends no media, upload names, inbox contents or support choices to the provider. The assistant has no tools to retrieve these records, edit photos, read or mark notifications, or select a calendar or accommodations. A help call for one of these topics returns the approved guide in the reply language. Safety checks exclude an older private exchange and all preceding turns from new model context without deleting the conversation. Keep personal details out of questions.

### Published information

[SiteGuidance](../app/Services/Assistant/SiteGuidance.php) reads the latest release through [PublishedContent](../app/Queries/PublishedContent.php). An exact FAQ question or the registration starter is answered locally. Other phrasing can use the read-only help tool. Try “What is BoruTutor?”, “How do I find a tutor?” or the text of a current FAQ question. Discovery answers use the same current eligibility rules as the public directory. Navigation includes Home, How it works, FAQs, About us, Contact us and the three planned services. Only server-defined paths go back to the provider. The browser gets the published service labels separately.

A public passage ends the tool round. Laravel screens it and the browser renders plain text in the passage language. The server never attaches editable copy to instructions, tool outputs sent to the model, or later model context. Past chats keep the answer seen at the time. Asking again reads the current release even inside that conversation. A refusal may return `restricted` for attempts to access drafts or change financial configuration.

### Workspace changes

A Staff member with at least one current view grant can get **My reviews**. Owners can get Staff accounts, roles, permissions, review queues, access history, Public content and Tutoring commission. Only a currently eligible Owner can retrieve guidance about the two publishing forms. Those topics contain procedural instructions only. The assistant cannot access drafts, policy versions or amounts. The server sends the provider only generic page purposes, category guidance, the selected activity where relevant, and approved navigation. It omits role names, assignments, IDs, Staff details, and audit records. Keep private data out of free text. The local screen can catch common secrets but cannot identify every personal name.

The browser sends the current authorization scope with each assistant request. The original Member overview keeps its conversation key. A changed activity selection or eligibility set rotates a per-session nonce. Privileged keys include category, readiness and access version. Suspension and security changes also invalidate sessions. A previous key cannot retrieve history or confirm a pending proposal. Account usage accounting remains tied to the same identity. A scope change gives no extra spend allowance.

The request Action checks current ownership before loading history, before each provider call, before executing a tool, and again before saving. It never holds a database lock over model I/O. Only the display proposal can change state. Staff invitation, revocation, assignment, and role editing must use their own confirmed forms. The [workspace browser checks](../README.md#browser-regression) compare navigation across four separate sessions.

There are no tools for identity recovery, security changes, private record lookup, financial decisions, or arbitrary network, file, or database access. The model has no authority to assign roles or approve business operations.

## Request and response reference

All [assistant routes](../routes/assistant.php) use Laravel web sessions. Send `X-AI-Scope` from `page.props.ai.scope` on every request. Mutations also require CSRF protection. The endpoints use private, non-cacheable responses.

| Request                                | Successful response                                                                                                                                               |
| -------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /assistant`                       | Up to 50 recent conversations with IDs and titles.                                                                                                                |
| `GET /assistant/{conversation}`        | Up to 100 recent messages in chronological order. Each has a role, text, and locale. Replies include provider origin and may include links or a pending proposal. |
| `POST /assistant/messages`             | A stream of newline-delimited JSON events.                                                                                                                        |
| `POST /assistant/confirm/{proposal}`   | The member's saved display preferences. Send an empty object.                                                                                                     |
| `DELETE /assistant/confirm/{proposal}` | HTTP 204. Cancels an unexecuted proposal for the member.                                                                                                          |
| `DELETE /assistant/{conversation}`     | HTTP 204. Deletes that conversation and its messages and tool records.                                                                                            |
| `DELETE /assistant`                    | HTTP 204. Clears the viewer's accessible conversations.                                                                                                           |

A request to start a conversation uses a fresh UUID for the send operation. For a follow-up, replace `null` with the conversation UUID from the previous `done` event.

```json
{
    "conversation": null,
    "message": "How can I change my password?",
    "page": "/settings/profile",
    "requestId": "106a3b3e-3065-4a88-81ed-ad38921802fd",
    "locale": "en"
}
```

The server marks each reply as `live`, `simulated`, `site` for server-supplied guidance, or `unknown` for older records. A historical label describes that reply even if the current provider has changed. An OpenAI failure never switches to a sample reply.

The message limit is 1,200 characters. The locale must match the server's current language. Use the pathname alone. Extra fields fail validation.

[AssistantResponder](../app/Services/Assistant/AssistantResponder.php) collects streamed text while the provider responds. It discards tool drafts and screens the complete reply. [SendAssistantMessage](../app/Actions/Assistant/SendAssistantMessage.php) rechecks the session and conversation before saving the turn. The browser then receives screened text chunks as `delta` events. A final `done` event includes the conversation ID and the complete message. Ignore blank lines used to detect disconnects.

While the provider streams, the browser shows a processing state. Text stays buffered until the server verifies the complete reply, session, and conversation. The first visible words can therefore arrive close to completion. If the server strips a language marker or commentary, it emits the safe answer as one chunk. Stop aborts the browser request. A disconnect can race a completed turn. Reopen **Past chats** before resending. Each provider round can incur a charge even if the reply never appears.

Before streaming starts, malformed input returns HTTP 422. A stale scope or locale returns HTTP 409. Inaccessible conversations return HTTP 404. During streaming, an `error` event carries a reason such as `unsafe`, `busy`, `limit`, or `unavailable`. No provider diagnostics appear in the stream.

### Tool protocol

The server sends the viewer's available function definitions with the Responses API request. A `function_call` must include a name, a call ID, and a JSON object encoded as a string. The argument limit is 256 bytes. PHP validates the exact keys and values before dispatch.

The server rechecks the active session, member eligibility, and conversation before running a web tool. With `store: false`, each follow-up round replays the [ordered response items](https://developers.openai.com/api/docs/guides/conversation-state), including assistant phase, encrypted reasoning when present, and the function call. A [function call output](https://developers.openai.com/api/docs/guides/function-calling) carries the same call ID. The server discards intermediate items after that turn. The model selects tools in live mode. Fixed test commands apply only to simulation.

Parallel calls are disabled. The server permits each tool once per turn and enforces `AI_MAX_TOOL_CALLS` up to three calls. The final round allows a text answer only. A malformed, repeated, or unknown call ends the turn without saving a proposal.

## Confirmation and replay protection

A display proposal belongs to one assistant reply in one member conversation. The server stores the exact encrypted target, the account's display revision, and a five-minute expiry. It gives the model only the confirmation requirement.

| Requested option          | Effect after confirmation                                                                                         |
| ------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| `light`, `dark`, `system` | Set only the theme.                                                                                               |
| `larger`                  | Advance one 25-point step. The server computes the exact target locally, up to 200%. At 200% it offers no change. |
| `contrast`                | Enable high contrast.                                                                                             |
| `reducedMotion`           | Enable reduced motion.                                                                                            |
| `resetPreferences`        | Restore all display defaults, including the system theme. The language stays the same.                            |

The browser shows the proposed value for the signed-in account. Typing "yes" cannot execute it. The confirmation endpoint checks that assistant access is still active. It never contacts OpenAI. A member can dismiss a proposal after local deactivation.

[ConfirmAppearance](../app/Actions/Assistant/ConfirmAppearance.php) locks the member and proposal in a database transaction. It checks account eligibility, session version, ownership, expiration, prior execution, and the display revision. A changed setting invalidates the proposal even if the member later restores the original value.

The confirmation calls [UpdateDisplayPreferences](../app/Actions/Preferences/UpdateDisplayPreferences.php), the same Action the display controls use. An unsuccessful write rolls back the execution mark. The browser uses the saved result. History includes the localized change after confirmation. Canceling expires the proposal for every tab.

## Privacy and retention

- [AiScope](../app/Services/Ai/AiScope.php) derives a guest scope from the session ID. A member scope uses the account ID and session version. The header detects stale pages. The server obtains the actor from the session.
- Guest conversations never transfer on sign-in. A member with the same session version can resume their own conversations after signing in again. Revoking access changes the available scope.
- The assistant stores encrypted conversation titles, message bodies, and proposed display settings. Ownership keys, timestamps, message roles, locales, and tool names remain queryable. A deleted account cascades to its conversations.
- [AssistantHistory](../app/Services/Assistant/AssistantHistory.php) includes at most four complete prior turns from the same provider. It stops at legacy records and provider changes. The model receives a generic save notice in place of the exact saved setting. The current message and prior message text share a 6,000-byte context budget. The provider request limit also counts instructions, tool schemas, and tool results.
- Conversations expire a fixed number of days after creation. `AI_RETENTION_DAYS` defaults to 14. Reads exclude expired records immediately. The [daily cleanup](../routes/console.php) runs `php artisan ai:prune` through the Laravel scheduler. The [usage ledger](ai.md) keeps verification costs separately from routine usage.
- A per-viewer lock prevents overlapping sends. The usage ledger rejects duplicate operations. No provider call holds a database transaction open. Deleting a conversation during generation prevents the late reply from recreating it.

These controls govern application history. Provider retention is separate. Local safety filters can miss sensitive content or inaccurate claims. Keep external processing disabled unless the required safeguards are in place.

## Security review

| Risk                                                   | Enforced control                                                                                                                                                                                         |
| ------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A user or model claims another account                 | Laravel resolves the actor. History queries require both the derived scope and the matching account ID or a guest record. Tool schemas accept no owner field.                                            |
| A stale window sends or receives a reply               | The server checks the scope at entry. After provider I/O, it checks that the original session still exists and rechecks the member under lock. The interface clears conversation state on scope changes. |
| A prompt requests secrets or invents a tool            | [AiSafety](../app/Services/Ai/AiSafety.php) screens user input, prior context, and completed text. The tool registry rejects unknown operations. Only the server chooses navigation destinations.        |
| Provider output contains unsafe markup                 | The browser displays text and a limited set of formatting elements. It checks the allowed destinations again before rendering links.                                                                     |
| An operator exposes private history during diagnostics | The usage report aggregates counts, tokens, and costs. Keep prompts, session IDs, provider payloads, and decrypted history out of logs.                                                                  |

## Register a future tool

1. Verify that the feature exists. Identify its existing route, policy, validation, and business Action. Classify the operation as public read, authorized read, low-risk proposal, or restricted. Leave restricted operations outside the registry.
2. Update `AssistantKnowledge` with approved user-facing guidance and the page's purpose. Revise the guide version when capabilities change.
3. Add a stable function name and strict object schema in `AssistantTools::definitions()`. Expose the function only to eligible viewers. Reject extra properties and use bounded values.
4. Add a matching branch in `AssistantTools::execute()`. Recheck authorization against the session actor. Return only the fields needed for the answer. Reject malformed arguments and unsupported calls before any action.
5. For a low-risk change, bind the proposed values to the record, owner, revision, and expiry. Add a separate confirmation control and cancellation path. Recheck the locked record before calling the existing Action.
6. Add a forward migration for the permitted tool name and its storage constraints. Update `SendAssistantMessage` and `AssistantHistory` to persist and display the result safely. Keep the execution record free of raw prompts and credentials.
7. Update the [assistant interface](../resources/js/components/assistant) and its permitted links. Follow the [six-language workflow](localization.md) and [accessibility guide](accessibility.md).
8. Add [deterministic evaluation fixtures](../tests/Feature/Assistant/AssistantEvaluationTest.php) for authorized use, refusal, malformed calls, hostile content, and provider failure. For changes, test stale revisions, replay, cancellation, and account switching.

Use the [test database safeguards](../README.md) before running `php artisan test tests/Feature/Assistant`. Run `bash tests/Browser/run.sh ai` separately with the browser prerequisites from the README. Both suites use simulated provider responses. They check application behavior and cannot establish live model accuracy.

[Context tests](../tests/Feature/Assistant/ContextTest.php) exercise page changes, follow-ups, language switching, tool replay, and revoked access. [Display proposal tests](../tests/Feature/Assistant/DisplayProposalTest.php) cover each preset. In simulation, send `simulate larger text`, `simulate high contrast`, `simulate reduced motion`, or `simulate defaults` to preview the corresponding controls. Confirming a simulated proposal changes the signed-in account's real display preferences.

## Finding tutors

[DiscoveryGuidance](../app/Services/Assistant/DiscoveryGuidance.php) recognizes bounded questions about approved teaching options. Try “Find me an Amharic-speaking Mathematics tutor for Grade 10” or “Show me online Physics tutors under 500 ETB per hour”. The server recognizes supported labels and price phrases, then runs [SearchTutors](../app/Actions/Discovery/SearchTutors.php). It supplies up to three current public profile links. An ambiguous budget needs a unit. A user can refine the criteria in [Find a tutor](http://localhost:8013/tutors). Language coverage of free-form questions varies. All six languages have localized guidance and ordinary search controls.

The local handler can explain comparisons and the matching rules. It has no access to the browser's transient comparison picks, device fix or support checklist. A request for the Member’s own saved list uses [SavedTutors](../app/Queries/SavedTutors.php) with the authenticated account. Tutor biographies, profile identifiers and private saved lists are excluded from model tool results. The separate public biography translation control still needs a deliberate request and the existing consent, source revision and spending checks. Opening a page of cards triggers no biography translations.

Use [the simulated browser check](../tests/Browser/discovery-ai.mjs) to compare links to the ordinary search and test refusal of private locations and unavailable accounts.

## Tutoring requests and proposals

[WorkGuidance](../app/Services/Assistant/WorkGuidance.php) answers marketplace questions locally. Public searches reuse the catalogue filters and link to eligible requests by subject and grade. The assistant points Members to their own workspace for negotiations. It receives no rival proposals, private invitations or learner rosters. Publishing, countering, selection and payment have no assistant tool.

Writing help in the request and proposal editors uses the existing opt-in [copyediting action](../app/Actions/Assistant/SuggestProfileWriting.php). Check the selected passage before sending. Only supply text suitable for the provider. Safety checks cannot identify every possible personal detail. A suggestion must preserve the word and number sequence. The user can edit or discard it. No form is submitted by accepting a suggestion. The separate public translation control uses the published revision and preserves the original text. Both features remain optional.

## Tutoring agreements

On the current agreement page, ask “Why am I paying 800 ETB?” or “What changed between these two versions?” [AgreementGuidance](../app/Services/Assistant/AgreementGuidance.php) opens the same authorized desk as the Member screen. It reports the latest submitted revision and compares it with its predecessor. It uses stored amounts and localized labels, regardless of the draft or history tab open in the browser. Open the revision itself for the complete lesson list.

The reply is local. The transcript retains a topic label in place of the private exchange. Agreement details, personal notes, wallets and numbers from the conversation stay out of model history. There is no tool for editing, accepting, reserving or paying. Type a request to accept the terms to verify refusal. With AI off, use the regular review, history and confirmation controls.

## Reservations and scheduling

Ask “When is my next Mathematics lesson?” or “Which lessons are reserved?” to see up to five matches on your upcoming agenda. From a booking, ask “Has my tutor accepted the schedule change?” or “Which available times can I propose?” [BookingGuidance](../app/Services/Assistant/BookingGuidance.php) uses the same role checks as the calendar. Times in local answers use Gregorian dates and Africa/Addis_Ababa. Open the linked booking to see the details in your selected calendar.

For a public availability check, try “Find Mathematics tutors online 2028-02-29 from 09:00–10:00” with a future date and Addis Ababa times. The [availability query](../app/Queries/Scheduling/Availability.php) checks the full requested interval. Results and suggested alternatives may change before confirmation.

The assistant reads locally, retains only a topic label for each scheduling turn and sends no appointment details to the provider. It cannot reserve, cancel, move, pay or accept a change. The ordinary calendar and confirmation forms remain available with AI disabled. [Simulated tests](../tests/Feature/Assistant/BookingAssistantTest.php) cover authorized guidance, refusals, privacy and occupied slots.

## Private conversations and notices

[MessageGuidance](../app/Services/Assistant/MessageGuidance.php) handles the messages and notifications workspaces and recognized communication questions locally. The usual safety screen still rejects secrets, injection and payment commands. Eligible Members receive general navigation to the two workspaces. The assistant has no message lookup, attachment, sending, case access or financial tool. The destination resolves participation again. Asking to read someone else's thread, post for the user or restore access cannot start an operation.

Only the localized topic placeholder enters assistant history for communication guidance. Site turns are excluded from subsequent model input. Thread data is fetched separately from page props, and a draft stays in the browser tab. Do not paste private material into general AI prompts. Text classifiers cannot reliably recognize every sensitive excerpt. The [simulated provider tests](../tests/Feature/Assistant/MessageGuidanceTest.php) cover six locales, refusals and follow-up isolation.
