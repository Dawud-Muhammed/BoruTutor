# BoruTutor assistant

The assistant explains account features in the active interface language. It can suggest authorized screens. A signed-in member can also ask for a theme change and confirm it with a separate button.

See the [AI operations guide](ai.md) for provider configuration, privacy controls, budgets, monitoring, and live verification. The [account architecture](architecture.md) describes the application operations that the assistant can explain.

## Capabilities and limits

[AssistantKnowledge](../app/Services/Assistant/AssistantKnowledge.php) contains the versioned account guide. It covers registration, mobile verification and replacement, password recovery, Google, two-factor authentication, passkeys, language, and display settings. It marks tutor search, booking, agreements, and payments as unavailable.

The server selects the viewer type, language, Google availability, and page purpose. A browser path is a hint. Only known paths for that viewer map to a page purpose. An unknown path becomes general help. The assistant cannot inspect form fields, errors, documents, records, or the screen.

The model can request only three tools. [AssistantTools](../app/Services/Assistant/AssistantTools.php) defines their schemas and checks every call again in PHP.

| Tool                 | Who can use it                                      | Accepted input                                     | Result and effect                                                                                                                                                                                                                                |
| -------------------- | --------------------------------------------------- | -------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `help`               | Guests and members                                  | One `topic` from `AssistantKnowledge::TOPICS`      | Returns a short approved guide. No account changes.                                                                                                                                                                                              |
| `navigation`         | Guests and members with access to their own account | Empty object                                       | Returns relative links with translated labels. Guest links cover sign-in, registration, recovery, and legacy enrollment. Member links cover the dashboard, profile, security, and appearance. Destination routes still enforce their own checks. |
| `prepare_appearance` | Members allowed to manage their own account         | One `appearance` from `light`, `dark`, or `system` | Proposes a theme for confirmation. Only the member control can save it.                                                                                                                                                                          |

There are no tools for identity recovery, security changes, private record lookup, financial decisions, or arbitrary network, file, or database access. The model has no authority to assign roles or approve business operations.

## Request and response reference

All [assistant routes](../routes/assistant.php) use Laravel web sessions. Send `X-AI-Scope` from `page.props.ai.scope` on every request. Mutations also require CSRF protection. The endpoints use private, non-cacheable responses.

| Request                                | Successful response                                                                                                                             |
| -------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /assistant`                       | Up to 50 recent conversations with IDs and titles.                                                                                              |
| `GET /assistant/{conversation}`        | Up to 100 recent messages in chronological order. Each has a role, text, and locale. Assistant replies may include links or a pending proposal. |
| `POST /assistant/messages`             | A stream of newline-delimited JSON events.                                                                                                      |
| `POST /assistant/confirm/{proposal}`   | The member's saved display preferences. Send an empty object.                                                                                   |
| `DELETE /assistant/confirm/{proposal}` | HTTP 204. Cancels an unexecuted proposal for the member.                                                                                        |
| `DELETE /assistant/{conversation}`     | HTTP 204. Deletes that conversation and its messages and tool records.                                                                          |
| `DELETE /assistant`                    | HTTP 204. Clears the viewer's accessible conversations.                                                                                         |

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

The message limit is 1,200 characters. The locale must match the server's current language. Use the pathname alone. Extra fields fail validation.

[AssistantResponder](../app/Services/Assistant/AssistantResponder.php) collects streamed text while the provider responds. It discards tool drafts and screens the complete reply. [SendAssistantMessage](../app/Actions/Assistant/SendAssistantMessage.php) rechecks the session and conversation before saving the turn. The browser then receives screened text chunks as `delta` events. A final `done` event includes the conversation ID and the complete message. Ignore blank lines used to detect disconnects.

Before streaming starts, malformed input returns HTTP 422. A stale scope or locale returns HTTP 409. Inaccessible conversations return HTTP 404. During streaming, an `error` event carries a reason such as `unsafe`, `busy`, `limit`, or `unavailable`. No provider diagnostics appear in the stream.

### Tool protocol

The server sends the viewer's available function definitions with the Responses API request. A `function_call` must include a name, a call ID, and a JSON object encoded as a string. The argument limit is 256 bytes. PHP validates the exact keys and values before dispatch.

The next request includes the validated call and a `function_call_output` with the same call ID. Stateless reasoning models can also return an encrypted reasoning item for this exchange. The application discards the item after the turn.

Parallel calls are disabled. The server permits each tool once per turn and enforces `AI_MAX_TOOL_CALLS` up to three calls. The final round allows a text answer only. A malformed, repeated, or unknown call ends the turn without saving a proposal.

## Confirmation and replay protection

A theme proposal belongs to one assistant reply in one member conversation. The server stores the exact encrypted theme, the account's display revision, and a five-minute expiry. The browser shows the proposed value for the signed-in account. Typing “yes” cannot execute it.

[ConfirmAppearance](../app/Actions/Assistant/ConfirmAppearance.php) locks the member and proposal in a database transaction. It checks account eligibility, session version, ownership, expiration, prior execution, and the display revision. A changed setting invalidates the proposal even if the member later restores the original value.

The confirmation calls [UpdateDisplayPreferences](../app/Actions/Preferences/UpdateDisplayPreferences.php), the same Action the display controls use. An unsuccessful write rolls back the execution mark. The browser uses the saved result. History includes the localized change after confirmation. Canceling expires the proposal for every tab.

## Privacy and retention

- [AiScope](../app/Services/Ai/AiScope.php) derives a guest scope from the session ID. A member scope uses the account ID and session version. The header detects stale pages. The server obtains the actor from the session.
- Guest conversations never transfer on sign-in. A member with the same session version can resume their own conversations after signing in again. Revoking access changes the available scope.
- The assistant stores encrypted conversation titles, message bodies, and proposed themes. Ownership keys, timestamps, message roles, locales, and tool names remain queryable. A deleted account cascades to its conversations.
- [AssistantHistory](../app/Services/Assistant/AssistantHistory.php) includes at most eight previous messages. The current message and prior message text share a 6,000-byte context budget. The provider request limit also counts instructions, tool schemas, and tool results.
- Conversations expire a fixed number of days after creation. `AI_RETENTION_DAYS` defaults to 14. Reads exclude expired records immediately. The [daily cleanup](../routes/console.php) runs `php artisan ai:prune` through the Laravel scheduler. Usage entries have a separate 30-day cleanup window.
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
