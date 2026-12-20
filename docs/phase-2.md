# BoruTutor Phase 2 engineering report

Members, Staff, and the Platform Owner share one identity system and use distinct workspaces. A Staff assignment must authorize a specific action on a specific set of records. The server must refuse the next unauthorized operation even if the old page is still open.

## 1. Executive verdict

Phase 2 is implemented and verified locally. The Owner created a role and assigned it to Staff A in Queue A. Staff B could not open A's record. After revocation, A's open page, second tab, queued job and assistant lost access. The development database still contains its original three Members. The [isolated demonstration](demo.md) contains the privileged examples.

**Model the Domain** kept account category, activity, role, grant and consent separate. **Boundary Discipline** put scope checks in queries, Actions and workers. **Make Operations Idempotent** shaped bootstrap, invitation consumption and catalogue synchronization. **Prove It Works** led to concurrent PostgreSQL tests and independent browser sessions.

## 2. Repository and documentation inspection

The review covered the starter's implementation, migrations, authentication and assistant flows, repository instructions, README, and the architecture, decision, language, accessibility, SMS and AI guides. The [Boru feature guide](reference/Boru_Complete_System_Feature_Guide.docx) informed staff controls and audit design. No institutional features were imported. The [escrow document](reference/Escrow_Payment_Flow.docx) informed the denial rules. Both documents retained their original checksums.

The separate progress and master guide documents were unavailable. The supplied Phase 2 brief governed Guides 03, 12 and 37, D03, D04, D06, D27, T03 and T04. [Settlement controls and F01 through F12](decisions.md#pricing-and-escrow-design) remain future acceptance requirements.

## 3. Initial baseline

The working tree was clean on `main` at `c615e5c`. The baseline reproduced 344 tests, 8,081 assertions and 367 translation entries per language. Development held 45 AI usage rows, including the earlier 37 verification requests. The other eight usage rows were already present before Phase 2.

The installed stack included PHP 8.5.13, Laravel 13.46, Fortify 1.45, Wayfinder 0.1.23, React 19.3.1, Inertia React 3.11, TypeScript 5.9.3, Tailwind 4.3.5 and PostgreSQL 18. No dependency or lockfile changed.

## 4. Account categories

A constrained `users.category` stores `member`, `staff` or `owner`. Verification and suspension remain separate. Mobile signup, legacy onboarding and Google enrollment lead to Member access only. The default, enum, input checks and guarded model fields agree. All three use the same Fortify login and session guard.

## 5. One Member and multiple activities

[The account and activity matrix](workspaces.md) identifies eligibility evidence and explains how to register a future source. Only the overview is available today. Tests use a single identity with multiple accepted eligibility fixtures. A selection changes the current context and never grants access by itself.

## 6. Initial Platform Owner

The interactive `borututor:bootstrap-owner` command requires a new number, a strong hidden password and confirmation, and one time-limited SMS proof. It checks for an existing owner again under a PostgreSQL transaction lock. A repeat does not promote a Member or create a duplicate. Additional owners and ownership transfers require a future workflow. See [initial setup](privileged-identities.md#create-the-initial-owner).

## 7. Staff invitation and lifecycle

A pending Staff account reserves an unused mobile. The owner can attach one initial scoped role in the same transaction and add others later. The invitation uses a 32-character random code, purpose and recipient binding, the existing challenge digest and encrypted outbox, a default 30-minute expiry, attempt limits, a resend cooldown and single consumption. Resend invalidates the old proof. Cancellation revokes dormant grants and releases the number.

The recipient sets a password and confirms an authenticator. Suspension revokes sessions. Reactivation requires a new login, preserves still-valid grants and cannot restore revoked grants or cancelled invitations. [The lifecycle guide](privileged-identities.md) describes the extra recovery proof.

## 8. Dynamic roles

The Owner composes named, described roles from supported permission codes. Assignments connect a Staff identity to a role and exactly one queue or record. Changes require reasons, impact review and current versions. Archiving ends active grants. Restoring a role makes it assignable again. It leaves those grants revoked.

## 9. Permission catalogue

The [permission reference](access-control.md#permission-catalogue) covers scope, availability and the synchronization command. `reviews.view` and `reviews.review` are active. `tutor_credentials.review` and `disputes.review` are reserved. Synchronization updates definitions by code and never adds role membership. The owner can see which roles use each permission.

## 10. Effective permissions

A matching active grant must supply the operation and its scope together. The server takes the union of the individually valid grants. A view grant in Queue A and a check grant in Queue B cannot authorize a check in A. Independently valid grants survive revocation of another grant.

| Operation                                                                             | Who                                                 | Required authority and scope                                   | Required relationship or refusal                                           |
| ------------------------------------------------------------------------------------- | --------------------------------------------------- | -------------------------------------------------------------- | -------------------------------------------------------------------------- |
| Register or sign up with Google                                                       | Guest                                               | Public entry, verified mobile                                  | Own identity only. Reject submitted privileges.                            |
| Edit account or confirm a display proposal                                            | Eligible account holder                             | Self-management, current session and any required proof        | Own account and current proposal only                                      |
| Switch activity                                                                       | Member                                              | Current activity provider                                      | Own eligibility. An activity label cannot prove consent.                   |
| Bootstrap                                                                             | Local authorized console operator                   | Initial setup, new identity and SMS proof                      | Never promote an existing account                                          |
| Invite, suspend, reactivate, assign, or revoke                                        | Platform Owner                                      | Owner administration, recent password and confirmed factor     | Staff target only. No self-administration.                                 |
| Edit or archive roles and inspect access history                                      | Platform Owner                                      | Bounded administration, current versions on changes            | No arbitrary code registration or audit rewriting                          |
| Allocate review work                                                                  | Platform Owner                                      | Eligible record reference and qualified Staff assignee         | Allocation supplies no right to inspect the evidence                       |
| Read reviews                                                                          | Staff                                               | `reviews.view` on this queue or record                         | Open, consented, no conflict and permitted by exclusive assignment         |
| Queue or execute a check                                                              | Staff and the worker acting for that Staff identity | `reviews.review` with view on the same role and matching scope | Recheck current authority, record and actor revisions. No approval effect. |
| Assistant navigation                                                                  | Current viewer                                      | Same server-side capabilities as the workspace                 | No private lookups or administrative execution                             |
| Impersonate, bypass consent, self-approve, redirect pending payout or manually settle | Nobody                                              | No grant exists                                                | Always refuse, including for the Owner                                     |

## 11. Queue and record enforcement

The [authorization query](../app/Services/Access/Authority.php) filters before search, counts, pagination and projection. Staff see only their authorized records. Owner assignment pages show record references. A missing or inaccessible record yields a localized 404. A wrong account category yields 403. A queue grant can have zero eligible records.

## 12. Revocation

Changes increment affected users' access versions inside the transaction. No durable permission cache is authoritative. Encrypted history, fresh navigation on browser history traversal, focus and reconnection checks, and visible-tab polling every 15 seconds limit stale display. Server checks apply to the next request immediately. A browser may still show previously delivered data until refresh. No mechanism can recall a previously viewed copy.

## 13. Administrative audit

`access_events` stores the actor category and reference, target, action, request identifier, outcome, timestamp and allowlisted changes and reasons. The interface supports search, outcome filters, details and pagination. Database triggers block ordinary update, delete and truncate operations. Failed administrative transactions record a separate failure after rollback. Authentication events stay in their existing log.

## 14. PostgreSQL changes

Two forward migrations extend users and challenge purposes and add seven tables. [The schema reference](access-control.md#data-relationships) lists keys, indexes, scope checks and category constraints. Empty queues A and B support allocation. No fictional record or privileged account entered development. The test database completed rollback and reapplication. Rollback refuses to discard populated operational history.

## 15. Member dashboard

The shared shell presents the current identity, verified mobile, security methods, settings and preferences. It hides the activity selector with only the overview available. No booking, tutoring or payment data is simulated on this dashboard.

## 16. Staff dashboard

The dashboard shows the viewer's role sources, authorized queues, permitted counts and eligible records. A Staff account with no grants has an empty workspace and no review navigation. The check records a timestamp and revision only.

## 17. Platform Owner dashboard

The overview reads Staff, active, pending, suspended, role and assignment counts from the database. Recent events link to access history. The Owner can search Staff, inspect effective grants, manage invitations, edit roles, inspect the catalogue and allocate review work.

## 18. Role and permission interface

The editor groups localized permission descriptions, scopes and sensitivity. Bulk selection operates on visible available options. An indeterminate checkbox shows mixed selection. Confirmations identify impact and require a reason. Stale edits refresh the affected draft or require a new selection. Invalid input retains localized feedback.

## 19. Localization

The six catalogues have 523 entries each, 3,138 in total. Key, duplicate, placeholder and generated schema checks passed. The browser displayed localized permission descriptions and preserved preferences across reloads. Names and descriptions entered by users remain in their submitted language. No external translation service processed administrative data.

## 20. Accessibility

The [WCAG 2.2](https://www.w3.org/TR/WCAG22/) A and AA engineering target guided keyboard, focus, reflow, status, label and contrast checks. Chromium inspected 38 Phase 2 accessibility trees, including dialogs and the drawer. The suite exercised 200% text, spacing, link emphasis, contrast, reduced motion and simplified display. Automated evidence cannot establish conformance or replace human testing with assistive technology.

## 21. Appearance and responsive layout

The new pages reuse the existing theme and reading preferences. Tests exercised Light, Dark, System, simulated operating-system changes, and preference persistence. Representative widths were 320, 375, 390, 768, 1024, 1440 and 1536 CSS pixels. A separate fixture pass covered 288 page, language and size combinations. Long prefilled values scroll within their input at narrow widths.

## 22. Assistant authorization

The [assistant guide](assistant.md#workspace-changes) covers navigation, context and tool execution. Authorization changes rotate the access context while retaining account usage limits. The server rechecks authority before model dispatch, tool execution, storage and proposal confirmation. Stale requests cannot restore old links or conversations. Only supported display proposals can write, after explicit confirmation.

## 23. Security review

Independent reviews used the [OWASP authorization guidance](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html) on least privilege, deny-by-default and per-request checks. Review corrected guest history encryption, stale form versions, numeric identifier validation, localized failure selection, invitation timestamps, lost activity eligibility, handoff between individually assigned reviewers and in-flight assistant checks.

Routes retain web CSRF middleware and session protections. Bound queries escape search wildcards. React displays user input as text. The audit writer accepts a limited set of metadata and reason codes. Passwords, invitation codes and other secrets are excluded. Existing Google sign-in, passkeys and Member recovery remain separate from privileged enrollment. No live AI call, external SMS, invitation email or financial operation was made for Phase 2.

## 24. T03 acceptance

Passed. Concurrent PostgreSQL sessions exercised owner creation, invitation consumption and revocation. Tests covered conflicting grants, duplicate grants, reserved permissions, consent withdrawal, reassignment, stale roles and archived roles. The real browser check used four separate login contexts and a fifth invitation recipient. Staff B and the Owner could not open A's record. After revocation A's stale POST returned 404, Back requested a fresh denied page, and the database worker recorded a skipped check. The assistant omitted the old link. The owner saw the revocation and denials in history.

## 25. T04 foundation

Passed at the contract level. One Member represented student, tutor, buyer, seller, guardian and group participation in isolated fixtures. Selecting an unearned activity failed. Removing current or alternative eligibility changed the context. Tests covered designated approval, guardian consent, accepted rosters, self-hire, frozen terms, self-approval, entitlement, publication and payout restrictions. Actual marketplace journeys remain pending.

## 26. Performance and redundancy

`WORKSPACE_METRICS=true DB_PORT=55433 vendor/bin/phpunit tests/Feature/Access/WorkspaceHttpTest.php` reproduces the query and byte measurements on the isolated test database. Complete the demo first. This test resets its database. Counts use authenticated Inertia requests with test sessions and a simulated provider. They exclude the login process, production session I/O and network transfer.

| Page                 | Queries with 1 and 20 Staff | Uncompressed response bytes with 20 Staff |
| -------------------- | --------------------------: | ----------------------------------------: |
| Member overview      |                           1 |                                    17,574 |
| Staff overview       |                           6 |                                    18,901 |
| Staff reviews        |                           7 |                                    18,934 |
| Owner overview       |                           6 |                                    18,188 |
| Staff directory      |                          10 |                                    20,723 |
| Staff details        |                          15 |                                    19,759 |
| Roles                |                           6 |                                    18,613 |
| Permission catalogue |                           3 |                                    18,365 |
| Queue management     |                           9 |                                    19,805 |
| Audit history        |                           3 |                                    18,175 |

The same run increased eligible review records from one to twenty. Query counts stayed constant. One review capability check took one query. Page queries batch relationships. Staff details have the highest query count because they also load assignment choices, effective sources and recent history. Assignment selectors still load candidate references, which will need server-side search at marketplace scale.

Production builds using the same installed dependencies emitted 744,483 and 844,363 JavaScript bytes before and after Phase 2. CSS grew from 79,808 to 86,782 bytes. Summing the entry and unique static imports for the Member dashboard gives 605,390 and 633,470 JavaScript bytes. These are file sizes, not timed network requests. The separate workspace pages load on demand. Six local language changes had a median visible update of 208 ms. The small sample supports no production speed claim.

## 27. Automated verification

The full PHPUnit suite passed 380 tests and 9,048 assertions. No test failed or was skipped. The focused performance run is a subset. It adds no tests to that total.

Composer validation, platform checks, security audit and `composer ci:check` passed. Artisan application information, route listing, migration status, translations, Wayfinder binding generation and tests passed. Pint, PHPStan, TypeScript, frontend checks, the production build, npm audit and Git whitespace checks passed. Both package audits reported zero known vulnerabilities. Live AI verification was excluded by design.

Early checks caught a missing Vite manifest entry before the build, an outdated browser dictionary fixture and test requests without the current Inertia version. The corrected checks passed with the actual assets, all interface groups and the current asset version.

## 28. Browser verification and evidence

The existing Playwright suite passed 105 account and 13 assistant and translation accessibility-tree inspections. It covered 1,344 localized layout checks and 84 translation layout checks. The separate integrated workspace run passed 93 layout checks and 2,149 sampled solid-color contrast comparisons. It verified the mobile drawer, collapsed sidebar, confirmations, scoped review actions, revocation, suspension, reactivation, invitation acceptance and mandatory authenticator enrollment. A simulated conflict check exercised five edit conflicts in each language. Twelve language switches retained Staff selection and localized feedback.

Open the local evidence directory `storage/app/phase1-screens/phase2`. It contains 15 redacted screenshots, `workspace.json`, `accessibility-access.json`, request measurements and regression results. Evidence uses fictional data and stays outside Git. See [repeat the browser check](demo.md#repeat-the-browser-check).

## 29. Development data preservation

The database and write role matched `borututor` on loopback port 55433. All resets and rollback checks used `borututor_test` and its matching role. Two migrations extended the 20-entry history to 22. Existing row digests matched after excluding the two new user columns. Counts remained three users, 13 sessions, 18 security events, two challenges, two SMS outbox rows, one conversation, four messages, one assistant execution, 45 AI usage rows, one translation source and two translated rows. The passkey table was empty before and after. PostGIS and btree_gist remained installed. The local worker was restarted while its queue was empty.

## 30. File inventory

The local [working tree inventory](../storage/app/phase1-screens/phase2/files.txt) lists every modified and new source path. No tracked file was removed. The implementation adds access Actions, queries, controllers, policies, a job, two migrations, bootstrap and demonstration commands, browser checks, tests and localized React pages. It edits the existing identity, session, assistant, navigation and language infrastructure. The private environment files, lockfiles and original reference documents were left intact.

## 31. Documentation

- [Project startup](../README.md) and [architecture](architecture.md)
- [Decisions and acceptance traceability](decisions.md)
- [Workspace routes, activities and future policies](workspaces.md)
- [Owner bootstrap and Staff lifecycle](privileged-identities.md)
- [Permissions, grants, record scope and audit](access-control.md)
- [Assistant](assistant.md) and [localization](localization.md)
- [Four-account demonstration](demo.md)

## 32. Local demonstration

Use this checkout on the configured machine. If the dedicated PostgreSQL process is already listening on port 55433, leave it running. To start the existing cluster when stopped, run the following command in its own terminal.

```bash
umask 077
~/.local/share/borututor/postgresql/run /usr/bin/postgres -D /data -p 55433
```

The local handoff includes a running demo at [port 8015](http://localhost:8015/login). Skip preparation while it is active. Stop this temporary service with `systemctl --user stop borututor-phase2-demo` before running PHPUnit, browser tests or CI. To resume with the same data after stopping the service, run `bash scripts/access-demo.sh start` in a terminal.

**Preparing fresh fixtures resets the test database and rotates demo credentials.** Stop an existing demo server first. Keep PHPUnit, browser tests and CI separate. From the project root, with Vite stopped, prepare a new demo as follows.

```bash
export DB_PORT=55433
npm run build
bash scripts/access-demo.sh prepare
bash scripts/access-demo.sh start
```

When the demo is already prepared and running, use only this command in a private terminal.

```bash
bash scripts/access-demo.sh credentials
```

1. Use separate browser profiles for [Platform Owner login](http://localhost:8015/login), [Staff A and B login](http://localhost:8015/login) and [Member login](http://localhost:8015/login). All redirect to the [appropriate dashboard](http://localhost:8015/dashboard). Recheck the terminal for a fresh authenticator code when needed.
2. As the Owner, open [Roles](http://localhost:8015/owner/roles). Create a role with **View assigned records** and **Request a record check**. Review the impact, select a reason and confirm. Inspect [Permissions](http://localhost:8015/owner/permissions).
3. From [Staff accounts](http://localhost:8015/owner/staff), open Staff A and assign the new role to Queue A. Inspect [Review queues](http://localhost:8015/owner/queues). Use **Invite Staff** to invite a separate fictional recipient. Run the worker command below, open [SMS Catcher](http://localhost:8015/sms-catcher) and use the code in a signed-out [invitation window](http://localhost:8015/staff-invitation).
4. As Staff A, open [My reviews](http://localhost:8015/staff/reviews) and **Sample A**. Copy its URL. Staff B must receive 404 on that URL. As A, ask the simulated assistant for `navigation`. Request a record check and leave the page open.
5. On the Owner's role page, remove check permission to stop checks while retaining view access. To remove the destination entirely, revoke A's assignment in Staff accounts. Retry the old action or URL. Ask for `navigation` again.
6. Drain the demo queue. Open [Access history](http://localhost:8015/owner/audit) and inspect the skipped check and denial. Suspend A and refresh the Staff window. Reactivate A and sign in again. Revoked access stays revoked.
7. Try the language menu, [Appearance](http://localhost:8015/settings/appearance), keyboard controls and 200% text. Reload and check the saved choices.

```bash
bash scripts/access-demo.sh work
```

For the persistent development site, use the [startup and inbox settings](../README.md). Run `DB_PORT=55433 composer dev` only if that site is stopped. In a shell with the same private SMS configuration, run `DB_PORT=55433 php artisan borututor:bootstrap-owner`. Use a new fictional number and complete the hidden prompts. Read the code in [development SMS Catcher](http://localhost:8013/sms-catcher). Use [development login](http://localhost:8013/login) and [Security](http://localhost:8013/settings/security) to enroll. The command has not created an owner on the developer's behalf.

## 33. Limitations and unresolved decisions

Professional linguistic review, including Afar and the other Ethiopian languages, remains pending. Chromium checks do not cover all browser and screen-reader combinations. The simulated provider verifies tool boundaries, not live response quality. SMS Catcher verifies local capture only. A person who loses every privileged factor and backup code needs a future identity-recovery process. Additional owners, transfer of ownership and large-directory selection remain future design work. Development and demonstration sites should use separate browser profiles because some cookies are shared across localhost ports.

## 34. Phase 3 readiness

The authorization foundation is ready for Phase 3 planning. Media storage, profile photo editing, tutoring, guardianship, messages, commerce and settlement have no new implementations. Each future policy must supply its own current relationship, consent and state evidence. No production rollout or Phase 3 work occurred.

## 35. Final Git status

The branch remains `main` at `c615e5c`. The initially clean working tree now contains 63 modified and 98 new files. The index is unchanged. No branch, commit, push or remote change was made.

Suggested Conventional Commit

`feat: add account workspaces, scoped staff roles, audited access controls and permission-aware assistance`
