# Staff roles and review access

A Staff member can open a record only when one current grant covers both the requested operation and that record. The subject, consent, state, and exclusive assignment can still block access. These rules implement T03 in the [decision register](decisions.md). For account setup, see [Platform Owner and Staff enrollment](privileged-identities.md).

## Identity and authority

| Category       | Authority                                            | Limits                                                                                                                 |
| -------------- | ---------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| Member         | Own account and eligible activities                  | Selecting an activity provides no proof of eligibility.                                                                |
| Staff          | A role granted for a queue or an individual record   | Each access requires an active account, a verified mobile, confirmed two-factor authentication, and a current session. |
| Platform Owner | Manage Staff, roles, assignments, and access history | Assignment screens display record references. The owner cannot read a private review through this authority.           |

The owner category has no global policy override. No role can administer accounts, impersonate consent, read unrelated conversations, approve its own evidence, or complete a transfer. The settlement restrictions in [R1 through R6](decisions.md#settlement-controls) still apply to future features.

## Permission catalogue

[ReviewPermission](../app/Enums/ReviewPermission.php) defines the supported codes. There are seven definitions as of Phase 5.1. Six are available for assignment. The five values in each seeder row describe one permission. They are its code, group, sensitivity, permitted scope types and availability. Six language catalogues provide the names and explanations in `lang/{locale}/governance.php`. Role names and descriptions come from the owner. Renaming a role leaves its permissions unchanged.

| Code                       | Availability | Scope and effect                                                                                 |
| -------------------------- | ------------ | ------------------------------------------------------------------------------------------------ |
| `reviews.view`             | Active       | View eligible records in one queue or a single eligible record.                                  |
| `reviews.review`           | Active       | Request a background access check for the same scope. The role must also contain `reviews.view`. |
| `profiles.review`          | Active       | Decide basic submissions in the assigned profile approval scope.                                 |
| `tutor_evidence.view`      | Active       | Read current evidence in the assigned credential review scope.                                   |
| `tutor_credentials.review` | Active       | Decide professional submissions with matching evidence access.                                   |
| `verification.revoke`      | Active       | Revoke a current approval with the corresponding decision permissions.                           |
| `disputes.review`          | Reserved     | Requires a future dispute policy. It grants no settlement authority.                             |

Branding, private content drafts, editorial translation, release and restoration remain Platform Owner operations. No combination of Staff review permissions unlocks them. Confirmation of a translation or credential inspection authorizes neither publication nor impersonation. An Owner managing Staff cannot use that authority to view an applicant’s private evidence.

The [isolated demo](privileged-identities.md#explore-isolated-demonstration-accounts) includes a basic reviewer with profile review only, a separate tutor reviewer with scoped evidence, decision and revocation permissions, a reviewer assigned to queue A, a Staff account with a revoked grant and another without grants. Each active reviewer role also has `reviews.view`. Sign in as different people in distinct browser profiles to compare their queues.

The migration adds empty queues **A** and **B**. `ReferenceSeeder` adds separate queues for profile approval, tutor credentials, voluntary offers and cases without granting access or creating records. Fictional records, roles, and identities belong to the isolated demonstration or tests. The review check records a timestamp and increments a revision. It makes no approval decision.

The [permission seeder](../database/seeders/PermissionSeeder.php) upserts definitions by code. Its standalone command is `php artisan db:seed --class=PermissionSeeder`. The default seeder runs the same synchronization. Repeated runs preserve assignments and history. New codes enter no role automatically. A foreign key prevents a reserved definition from joining a role. Retiring a used code requires an explicit migration of existing role memberships.

## Data relationships

| Table                                | Invariant                                                                                                                                                                                   |
| ------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `users`                              | Category, session version, access version, and suspension are separate. A composite key lets PostgreSQL require a Staff identity for each grant and exclusive assignment.                   |
| `roles`                              | Names are unique after trimming and case folding. A version protects edits and the affected Staff list. Archived roles remain available for inspection.                                     |
| `permissions` and `role_permissions` | A permission has one stable code. The composite primary key prevents duplicate membership in a role.                                                                                        |
| `staff_grants`                       | One Staff account, one role, and exactly one of `queue_id` or `record_id`. A partial unique index with `NULLS NOT DISTINCT` prevents duplicate active grants. Revocation preserves the row. |
| `review_queues` and `review_records` | A record belongs to one queue. Consent defaults to false. The optional assignee must differ from the subject.                                                                               |
| `access_events`                      | Each event retains actor and target references independently of future account or role changes.                                                                                             |

The [migration](../database/migrations/2026_12_21_000002_create_access_tables.php) indexes role usage, queue and record lookups, and event history by actor, target, and action. Rollback refuses to drop populated operational data or audit evidence.

## Effective access

[Authority](../app/Services/Access/Authority.php) checks the account against the database. Its review query requires an open record, affirmative consent, a different subject, and either no exclusive assignee or the current Staff member. A correlated SQL `EXISTS` then requires a matching active grant, an active role, and an available permission for that scope. A missing scope never means all records.

The [review policy](../app/Policies/ReviewRecordPolicy.php), Staff list queries, record detail, and background check use the same rules. Search, counts, and pagination operate on the authorized query. A grant for one record exposes no queue-wide listing. An inaccessible record and an unknown record both return 404. A queue grant can remain valid when its eligible count reaches zero.

Consider a Staff member with a Reader role for queue A and a Checker role for queue B. Reader contains View. Checker contains View and Review.

| Request                                       | Result                                                                                        |
| --------------------------------------------- | --------------------------------------------------------------------------------------------- |
| Open an eligible record in A                  | Allowed by Reader.                                                                            |
| Request a check in A                          | Denied. Checker covers B only.                                                                |
| Request a check in B                          | Allowed by Checker for an eligible record.                                                    |
| Add Checker for one record in A               | Only that record in A becomes eligible for a check.                                           |
| Revoke that individual grant                  | Reader still permits viewing in A. Queue B is unchanged.                                      |
| Assign the record exclusively to someone else | Both Reader and an individual grant lose access to that record while the restriction applies. |

**Review queues** lets the owner narrow access to one already authorized Staff member. A handoff checks the recipient's underlying grant, current eligibility, and conflicts before replacing the exclusive assignment. Releasing that assignment restores access under surviving grants. To end a grant permanently, revoke it in **Staff accounts**.

## Changes and outstanding work

[ManageRoles](../app/Actions/Access/ManageRoles.php) requires a nonempty permission set on creation. An edit can remove the final permission. Existing assignments then confer no capabilities. Adding permissions later affects those assignments, so the editor displays the affected people. Archiving revokes every grant for the role. Restoring the role permits new grants and leaves old grants revoked.

[ManageGrants](../app/Actions/Access/ManageGrants.php) rejects stale Staff and role versions. Assignment changes advance the role version so an open editor cannot confirm an obsolete impact preview. A pending invitation can hold initial grants. Access begins only after verification and enrollment. Cancellation revokes those grants. Suspension blocks all access and ends sessions. Reactivation leaves explicitly revoked grants and previous sessions invalid.

Administrative writes take the transaction-scoped PostgreSQL advisory lock for `borututor.access` and lock the affected rows. The owner check runs again under that lock. Review submissions and workers take the corresponding shared lock. Reviews can proceed concurrently while administrative changes wait for in-progress checks. Once revocation commits, subsequent checks must see the change.

Grant, role, and reassignment changes increment the affected accounts' `access_version`. The workspace and assistant use that version to discard stale context. No persistent permission snapshot authorizes a record.

[QueueReview](../app/Actions/Access/QueueReview.php) submits an encrypted job to the database queue. The job carries the Staff and record identifiers, session and access versions, record revision, and correlation ID. [CheckReview](../app/Jobs/CheckReview.php) checks the versions and current authorization before writing. A duplicate job for the old revision cannot update the record twice. Any access version change invalidates outstanding checks for that Staff account, even if another grant would allow a fresh request.

## Member and tutor review

A Member submits from `/profile` or `/profile/tutor`. Each kind gets its own review record in the corresponding reference queue. The initial submission grants review consent. Each subsequent submission adds a revision to that record. Its identifier and queue also appear in the Owner's assignment tools. A queue grant covers eligible shared records. A record grant covers one named record. An exclusive assignment further restricts either grant.

Use the Owner's Roles and Staff screens to grant `reviews.view` alongside the required permissions on the same role. For a basic reviewer add `profiles.review` for **Profile approval**. For a credential reviewer add `tutor_credentials.review` and `tutor_evidence.view` for **Tutor credentials**. Grant `verification.revoke` selectively. Assign neither role to a Member. A background review check cannot approve a submission.

[VerificationPolicy](../app/Policies/VerificationPolicy.php) applies scope before counts, search, pagination and detail. The dashboard count and `/staff/verifications` show the current workload. A queue has no single recipient, so shared work stays in this restricted view. The Member's existing inbox receives submission and decision events. It contains no feedback, certificate or private link. Feedback is available after authentication. Internal notes stay in scoped review history.

[ReviewSubmission](../app/Actions/Verification/ReviewSubmission.php) checks current authority inside the shared access lock, then locks the Member, profile and submission. Decisions on inactive accounts, the reviewer's own record, stale revisions and closed reviews fail. Professional approval requires a successful evidence access event by this reviewer for every current document on this submission. Opening a document records delivery. The reviewer remains responsible for assessing authenticity.

Decision and withdrawal events are append-only. PostgreSQL applies each valid status transition to the matching submission. Encrypted notes and feedback remain separate from the audit trail. The Owner can inspect event references and outcomes without certificate access. A transactional inbox job loads the current revision again before delivery. A stable notification ID prevents replay from creating a second message. See [workflow and concurrency tests](../tests/Feature/Profiles).

## Audit evidence and T03

Only the current, active Platform Owner can open `/owner/content` and `/owner/commission`. Publishing authority is independent of all review grants. The Owner reviews saved revisions privately and confirms publication or restoration. A commission review is bound to that Owner, browser session and current version for 15 minutes. History includes version references and reason codes. Editable copy, commission review tokens and credentials stay outside the audit record.

**Access history** shows the owner who acted, which reference changed, the outcome, the reason, and the redacted changes. [AccessAudit](../app/Services/Access/AccessAudit.php) retains identifiers, approved permission codes, status, and revision data. Reasons come from a fixed list. Authentication events remain in `security_events`. The audit snapshot excludes credentials, contact details, invitation codes, role descriptions, and document contents.

Successful changes and their audit rows commit together. The administrative transaction handler records failures after rollback. Record denials and skipped jobs have distinct events. A PostgreSQL trigger rejects updates, deletes, and truncation of access history. Database administrators with schema privileges remain trusted.

Run these checks on the isolated `borututor_test` database and role while other database-resetting suites are idle.

```bash
php artisan test --filter='ScopedAccessTest|ConcurrentRevocationTest'
```

[ScopedAccessTest](../tests/Feature/Access/ScopedAccessTest.php) holds a previously opened record, queues a real database job, revokes the grant, and retries with the original Staff identity. It runs the queued job and verifies that the check timestamp stays empty. It also checks the removal of the assistant's review link and the `grant.revoked`, `review.denied`, and `review.skipped` events. The queued and skipped events share a request ID. [ConcurrentRevocationTest](../tests/Feature/Access/ConcurrentRevocationTest.php) verifies that a concurrent retry waits, then rejects the stale version.

Future review domains need their own authoritative state, consent, conflict, and eligibility rules. Scope each protected query before selecting fields. Recheck the same rules inside each mutation and job. Changes to record state or consent must advance the record revision and invalidate affected access contexts. Private media and messages require their own relationship checks.

## Workspace regression checks

Run `bash tests/Browser/run.sh access` using the [browser regression setup](../README.md#browser-regression). The runner creates fictional identities through [the guarded user factory test](../tests/Browser/WorkspaceAccountsTest.php). It exercises password and authenticator login, scoped assignment, denials, suspension, revocation, invitations and assistant navigation. Only the test process holds the generated credentials. No development accounts are changed.

### Phase 2 baseline

The initial implementation passed 380 tests and 9,048 assertions. Its measurements below describe the Phase 2 build at `6309c07`. The original local evidence is in `storage/app/phase1-screens/phase2`.

`WORKSPACE_METRICS=true vendor/bin/phpunit tests/Feature/Access/WorkspaceHttpTest.php` reproduces the query and byte measurements on the isolated test database. This test resets its database. Counts use authenticated Inertia requests with test sessions and a simulated provider. They exclude the login process, production session I/O and network transfer.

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

## Private conversation authority

[ConversationContexts](../app/Queries/Messaging/ConversationContexts.php) offers only open business records for the current Member. [ConversationPolicy](../app/Policies/ConversationPolicy.php) checks the current account, session version, business record and original participation again on each use. Suspension, an invalid session or loss of the tutor’s professional approval blocks access. Knowing an identifier, having a saved tutor or receiving an earlier notice confers no permission.

| Context and business state                                                                              | Permitted people                                                                                         | Read history and download bound files | Send and attach | When authority changes                                                                                                  |
| ------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- | ------------------------------------- | --------------- | ----------------------------------------------------------------------------------------------------------------------- |
| Open request, pending or accepted invitation                                                            | Request customer and invited tutor                                                                       | Yes                                   | Yes             | Decline, cancellation or a superseded invitation removes access.                                                        |
| Open request, active proposal                                                                           | Customer and that proposal’s tutor                                                                       | Yes                                   | Yes             | Decline or withdrawal also restricts its linked invitation. Competing tutors can read only their own threads.           |
| Closed or hired request, existing negotiation                                                           | Its original customer and tutor, while the current revision and relationships still match                | Yes                                   | No              | Withdrawal, loss of authority or an ineligible revision hides the thread.                                               |
| Invitation, hire or agreement alone, unpaid reservation, expired, cancelled, replaced or review booking | Nobody gains booking access                                                                              | No                                    | No              | A separate booking conversation requires confirmation. Negotiation history stays separate.                              |
| Confirmed individual lesson or approved voluntary lesson                                                | Student and agreed tutor                                                                                 | Yes                                   | Yes             | Revoking the underlying guardian link blocks the linked arrangement. A payer has no independent message access.         |
| Confirmed or voluntary family booking                                                                   | Named customer, exact learners on the accepted roster and tutor                                          | Yes                                   | Yes             | A changed roster or revoked link restricts the thread. A guardian who only pays is excluded.                            |
| Confirmed or voluntary group booking                                                                    | Tutor, leader and original approved participants under their exact active memberships                    | Yes                                   | Yes             | A removed or departed participant immediately loses all access. A new invitation or later rejoin grants no old history. |
| Changed active group with an existing thread                                                            | Tutor and surviving original memberships while the same leader and teaching requirements remain eligible | Yes                                   | Yes             | The stale booking link is withheld. Archiving the group ends access. No new thread can start under the changed roster.  |
| Other Member, Staff or Platform Owner without an applicable party relationship                          | Nobody on the strength of account category                                                               | No                                    | No              | Review permission, observation and assignment to a profile review confer no message rights.                             |

Withdrawal of consent attached to the signed booking terms restricts that booking thread. A conversation gives no approval, payment, dispute, observation or scheduling authority. Chat text cannot amend an offer or price. Each booking has its own history even when several bookings share an agreement.

### Reporting a concern privately

Open the study group and choose **Private concern**. [ReportParticipantConcern](../app/Actions/Groups/ReportParticipantConcern.php) checks the active membership, encrypts the report separately and records its submission. Only the submitting participant receives the acknowledgement. The group conversation, tutor and leader receive no report. No case reviewer is assigned at this stage. An attempt to use a concern as a support conversation is rejected. Future case communication requires an explicit case relationship, purpose, assigned reviewers and audited access.

### History and file controls

The [conversation migration](../database/migrations/2026_12_31_000100_create_conversations.php) requires exactly one invitation, proposal or booking foreign key and a unique conversation per source. A trigger checks original parties at insertion. Updating the source or changing a stored membership is prohibited. The participant key is the conversation and user pair. Its reverse index supports lookup by account. Activity sorts by update time and conversation ID. A participant keeps a single position that must reference a message in this thread. The sender and operation ID identify a retry.

[Message files](../app/Queries/Messaging/Attachments.php) belong to the uploading Member and conversation. Up to three JPEG, PNG or static PDF uploads of up to 2 MiB each are accepted per message. [EvidenceDocument](../app/Services/Media/EvidenceDocument.php) flattens each accepted document to a metadata-free JPEG for encrypted private storage. An unused upload expires after one hour. A bound file is retained with the recorded message and can only be downloaded under current read authority. Revocation hides history and file access while preserving the records. Successful sends and downloads record internal references in the audit log. The application can decrypt the content.

### Verification under concurrent changes

[ConversationAuthorityTest](../tests/Feature/Messaging/ConversationAuthorityTest.php) exercises the matrix, including the private reporting boundary. [ConversationConcurrencyTest](../tests/Feature/Messaging/ConversationConcurrencyTest.php) uses two independent PostgreSQL sessions. Each overlap waits for `pg_blocking_pids` to identify the holder before allowing the first transaction to commit. [ConversationLocks](../app/Services/Messaging/ConversationLocks.php) takes shared locks on the request, relevant accounts, relationship rows and business source before an exclusive lock on the conversation. Linked and family records also take the existing shared relationship lock before account locks. The policy repeats its checks after waiting.

The PostgreSQL experiments observed the following outcomes in both orders where the operations differ.

- Concurrent starts returned one conversation and one pair of participants. Duplicate sends and a retry after losing the receipt retained one message and one recipient job for that command. An unrelated conversation progressed while the original was locked.
- A send committed first could bind its own staged file. Removal committed first rejected the send and left the file unbound. Subsequent downloads by the removed Member failed in both orders. A booking moved to review similarly blocked subsequent communication.
- A surviving Member’s group send queued three recipient jobs before removal and two afterward. A worker running after revocation skipped the removed recipient. A notice already stored before revocation disappeared from the recipient’s accessible inbox.
- Two workers and a replay produced one notice. The later preference write prevailed. Disabling message notices before the worker acquired its locks suppressed delivery without losing the original message.
- Concurrent reads retained the highest seen message ID. A newer arrival stayed unread. Rolling back a tentative send discarded its message, successful audit record and queue work, and a subsequent retry succeeded once.
