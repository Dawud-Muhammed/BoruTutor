# Account workspaces and Member relationships

A person signs in once. The server chooses a workspace from the current account category. Public registration and Google signup always create a Member. Only the owner bootstrap and Staff invitation operations create privileged identities. A guest has no stored category.

## Account and activity matrix

| Identity       | How it starts                                                             | Workspace and relationship                                                  |
| -------------- | ------------------------------------------------------------------------- | --------------------------------------------------------------------------- |
| Visitor        | Unauthenticated request                                                   | Public pages, registration, login, or a recipient's invitation form         |
| Member         | Mobile verification                                                       | Own account overview, settings, and security                                |
| Staff          | Accepted invitation, verified mobile, password and authenticator          | Assigned work, limited by the current role, scope, state and consent        |
| Platform Owner | Restricted console bootstrap, verified mobile, password and authenticator | Staff administration, role composition, queue allocation and access history |

The [AccountCategory enum](../app/Enums/AccountCategory.php) and database constraint agree. A suspended identity retains its category. A pending Staff identity reserves its mobile number. Members cannot claim a pending invitation by restarting registration or changing their mobile number. See [privileged enrollment](privileged-identities.md).

## One Member across activities

[MemberActivities](../app/Services/Access/MemberActivities.php) supplies the overview for an eligible Member. No marketplace provider is registered in Phase 2. The selector appears only when there is a choice. Each future feature can bind an [ActivitySource](../app/Contracts/ActivitySource.php) and tag it with the interface name in the service container. Each source must return [Activity](../app/Enums/Activity.php) values backed by current business records for that Member.

The server validates a submitted activity against a fresh identity and current eligibility. The selection belongs to the session. It supplies page context only. The selected activity and a changed eligibility set rotate the conversation context and invalidate encrypted history. If the current option disappears, the overview replaces it. Language and display preferences remain on the user.

| Future activity   | Required evidence for the corresponding operation                                   | Examples of refusal                                                                       |
| ----------------- | ----------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| Student           | Own request, eligible different tutor, applicable agreement and designated approval | Self-hire, unrelated booking, another customer's approval                                 |
| Guardian          | Accepted link to this learner and explicit authority for this operation             | Payment alone cannot authorize lesson observation, message access, or delivery approval   |
| Tutor             | Verified professional identity and correct agreement participant                    | Self-review, approval of own delivery, changed frozen terms or pending payout destination |
| Group leader      | Designated leader, accepted roster and agreed terms                                 | Unaccepted participant, unilateral changes to a frozen roster                             |
| Group participant | Accepted invitation and own session relationship                                    | Changing the agreement, triggering settlement or seeing another person's finances         |
| Creator or seller | Ownership of the submitted work and the applicable publication decision             | Self-publication and self-granted access                                                  |
| Buyer             | Own valid purchase and active entitlement                                           | Another buyer's protected file or unrelated order                                         |
| Volunteer         | Approved offer and the applicable learner relationship                              | Self-approval and access outside the accepted arrangement                                 |

[RelationshipPolicy](../app/Policies/RelationshipPolicy.php) expresses necessary checks. [MemberActivitiesTest](../tests/Feature/Access/MemberActivitiesTest.php) exercises them using isolated identities and eligibility fixtures. They do not open routes or create business records. A future policy must load its own evidence from the server. Never take a consent flag, approver, eligibility state or accepted roster from a form as proof.

## Dashboard and route map

The shared [layout](../resources/js/layouts/app-layout.tsx) retains the logo, initials, display controls, language, keyboard skip link, sign-out, mobile drawer and floating assistant. The [workspace properties](../app/Services/Access/Workspace.php) expose the viewer's category, readiness, activities, opaque version, review navigation flag and notice. Only the relevant page query returns operational data.

| URL                                                                        | Rule                                                                                                                            |
| -------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| `GET /dashboard`                                                           | Eligible viewer. Each category gets a different Inertia page. An incomplete privileged setup goes to Security.                  |
| `GET /workspace/version`                                                   | Current viewer only. Visible privileged or multi-activity workspaces check on focus, reconnect and every 15 seconds.            |
| `POST /workspace/activity`                                                 | Eligible Member only. Reject unknown, privileged or unearned activities.                                                        |
| `GET /owner/staff` and `GET /owner/staff/{person}`                         | Owner only. Search by name or status. Inspect assignments, effective permissions and relevant events.                           |
| `POST /owner/staff` and `POST /owner/staff/{person}/{operation}`           | Owner only. Invite or use the explicit assign, revoke and status endpoints. An invalid initial grant rolls the invitation back. |
| `GET /owner/roles`, `GET /owner/roles/{role}` and `GET /owner/permissions` | Owner only. Inspect role impact and supported operations. Save through the corresponding role POST routes.                      |
| `GET /owner/queues` and `POST /owner/queues/{record}/reassign`             | Owner only. Allocate a record reference to a qualified assignee or remove exclusivity.                                          |
| `GET /owner/audit`                                                         | Owner only. Search actions or numeric references and filter by outcome. No edit endpoints.                                      |
| `GET /staff/reviews` and `GET /staff/reviews/{record}`                     | Staff with a matching current view grant. Query results and totals obey the same constraints.                                   |
| `POST /staff/reviews/{record}/check`                                       | Staff with a scoped check grant. A queued job checks the current record, actor and authority again.                             |

Owner and Staff operational routes require a recent password proof. Wrong categories receive 403. Missing and inaccessible individual records both yield 404. An open page can retain already rendered information until revalidation. It cannot authorize another request. Returning through browser history forces a fresh request. See [Staff authorization](access-control.md) and [assistant context](assistant.md#workspace-changes).

## Messages and notifications

Members can open **Messages** from the dashboard or navigation. Choose a conversation or start one from an eligible invitation, proposal or confirmed booking. Each record has a separate history. Use the short booking reference to distinguish lessons with the same tutor. **Read only** means you can review the discussion while access remains valid. In a study group, **Private concern** opens the group's confidential form.

- Send up to 4,000 characters and three learning materials. Each file can be a JPEG, PNG or static PDF of one to three pages, up to 2 MiB. Each download is a flattened JPEG. **Sent** confirms server acceptance. If a reply is interrupted, retry the unchanged draft. Leaving the conversation discards unsent text.
- Open the bell for recent notices or **View all notifications** to filter by category and read state. **Notification preferences** controls optional notices. Essential notices stay on. Disabling message notices leaves conversations and their unread counts intact.
- Opening a notice marks that notice read. **Mark all as read** uses the delivery boundary of the unfiltered inbox, so a new arrival stays unread. In a conversation, **Mark as read** covers messages and their notices through the latest loaded message.

The [update listener](../resources/js/hooks/use-communication.tsx) checks the server after a live signal, on return to the tab and on reconnect. A visible tab checks every 20 seconds when live updates are disabled or every minute when connected. After a socket failure it checks access before retrying at increasing intervals of two, four and eight seconds. Each handshake has six seconds to complete. Failed HTTP checks back off for up to two minutes. Use **Refresh** to check sooner. An offline tab may still show previously loaded text until the server can recheck access. Try the [isolated messaging scenarios](privileged-identities.md#try-private-messages-and-notices).

## My bookings

Open **My bookings** from the Member dashboard, navigation or a booking notification. [The calendar](../app/Queries/Bookings/BookingCalendar.php) combines teaching and learning under one identity. Dashboard counts cover upcoming lessons, distinct reserved bookings and pending changes to upcoming lessons. The agenda starts with 31 days from today. Filter by status or teaching format, move to earlier dates for history or open a lesson for details. The grid and agenda share a page of up to 50 lessons.

- The named customer can open **Review reservation** from the current accepted agreement or **Ready for review**. Check the revision, roster, dates and amount before confirming the selected payment groups together. A conflict leaves the entire selection unreserved.
- **Reserved** holds time until the displayed deadline while payment confirmation is pending. Expired reservations require a fresh review. Approved voluntary lessons confirm on reservation. The paid confirmation example uses a simulation.
- The customer and tutor can propose a time, withdraw their own proposal or respond to the other party. The original lesson stays in place until acceptance succeeds. Cancellation requires a reason. **Review required** leaves the appointment in place. An unpaid hold still expires at its original deadline. The page issues no payment or refund.
- [BookingPolicy](../app/Policies/BookingPolicy.php) checks the current relationship. A payer can see the applicable amounts. An ordinary learner sees their schedule without other learners’ details or prices. Neither role alone grants scheduling authority. Staff and Owner permissions grant no private calendar access.

Try the [isolated booking scenarios](privileged-identities.md#try-the-booking-scenarios). See the [booking routes](../routes/bookings.php) and [keyboard checks](accessibility.md#booking-and-calendar-checks).

## Guardians, study groups and observation

A Member can have several relationships at once. The dashboard links go to [Family](http://localhost:8013/family), [Study groups](http://localhost:8013/groups) and [Observation requests](http://localhost:8013/observation). Each page reads the signed-in Member's own records. Staff review permissions and Owner access confer no family or group membership.

| Who                   | What the Member can do                                                                                                    | Where the authority stops                                                                                                   |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| Guardian              | Request an exact verified number, cancel a request, choose an accepted learner, save or revise a family plan, end a link  | Pending requests grant no access. Acceptance is an application relationship. It establishes no legal proof of guardianship. |
| Learner               | Accept or decline a request, see their own links and revoke a link                                                        | An individual learner retains approval and dispute authority, even with a guardian payer.                                   |
| Named family customer | Accept terms for the family and represent it in future delivery decisions or disputes                                     | Selection is limited to the guardian and chosen learners. Payment belongs to the named payer.                               |
| Study group leader    | Create, invite, cancel, remove and archive. Accept group terms and represent it for future payment and delivery decisions | The creator leads only this group. Loss of eligibility blocks commitments for review. No replacement is inferred.           |
| Participant           | Accept or decline an invitation, see the accepted roster, leave and report a concern privately                            | The leader pays one total. Private reimbursements stay outside BoruTutor. A report changes no financial authority.          |
| Potential observer    | Request observation for one linked learner's specific arrangement                                                         | The tutor and **every** learner must consent. Silence, refusal, cancellation, supersession or withdrawal blocks access.     |
| Tutor or learner      | Decide for themselves and withdraw their own consent                                                                      | A host notice requires human action for anyone already inside an external call. There is no external meeting connection.    |

### Who can agree

Only the named customer and selected tutor can open the [agreement desk](../app/Queries/Agreements/AgreementDesk.php). Being a payer, ordinary participant, reviewer or site Owner grants no additional signature. The customer can select specific agreed learning arrangements for the named tutor. Withdrawal hides the arrangements on further reads and flags affected terms for review. A dashboard link or an old notification always leads through the current access checks. Agreement consent has no effect on observation decisions.

### How an edit affects a decision

[RequestGuardianLink](../app/Actions/Family/RequestGuardianLink.php) returns the same outward receipt for an unknown number, with a keyed digest and last four digits. A later owner of the number cannot claim it. Either party may end an accepted link. [SaveFamilyRoster](../app/Actions/Family/SaveFamilyRoster.php) resolves link IDs under the guardian, validates the whole draft, keeps each grade and its subjects together and checks a version before replacement. Refreshing a stale learner URL after revocation fails. A roster referencing a revoked link becomes unavailable. Create a new plan for remaining learners.

[CreateStudyGroup](../app/Actions/Groups/CreateStudyGroup.php) requires approval of the basic profile. Studying together requires no tutor qualification. [DecideGroupInvitation](../app/Actions/Groups/DecideGroupInvitation.php) checks the intended recipient, current eligibility, group status and expiry after acquiring locks. The membership references an accepted invitation, with a single exception for the original leader. Pending and declined invitations never fill a roster place. Each membership change advances the version. An archived group retains its history. [Private concerns](../app/Actions/Groups/ReportParticipantConcern.php) bind encrypted text to the reporter's membership. Only the reporter gets an acknowledgement. Review routing and formal disputes are future work.

[FreezeRoster](../app/Actions/Participation/FreezeRoster.php) is an internal entry point for tests and the isolated demo. One invocation represents one independent arrangement. Before creating a revision it checks the current grade, subject, teaching language and format choices under lock. Retiring a choice leaves earlier revisions intact. It copies stable identities, grade and subject codes, format, language, tutor, payer, customer and any nominated link. The header is inserted last. A deferred foreign key requires that header at commit. Database triggers then prevent additions, edits and removal. The source remains editable. A later change requires a new proposal and acceptance. [ReserveBooking](../app/Actions/Bookings/ReserveBooking.php) derives participants from the accepted arrangement. A customer cannot submit a replacement roster during reservation.

[ParticipantAuthority](../app/Queries/ParticipantAuthority.php) reloads identities and the exact revision. A false current check blocks new authority pending review. The historical payer stays identifiable for a future receipt. The operation checks are prerequisites. Future delivery must also require the applicable pending state and an explicit decision. [RosterTotal](../app/Services/Participation/RosterTotal.php) checks an explicit basis, exact count and integer santim total. Three learners at a flat 80,000 santim still cost 80,000, while 30,000 explicitly per learner gives 90,000. These are test inputs only. Each future quote needs visible terms and explicit acceptance. Paid and voluntary tutoring require the same participation and privacy checks.

[RequestObservation](../app/Actions/Observation/RequestObservation.php) requires a current external guardian and a frozen link. [RecordObserverConsent](../app/Actions/Observation/RecordObserverConsent.php) records one participant's answer at a time. [WithdrawObserverConsent](../app/Actions/Observation/WithdrawObserverConsent.php) appends a withdrawal, preserves the original answer and queues a host alert. A participant can still withdraw their own permission if another account becomes temporarily ineligible. That view omits the observer’s name and other people’s decisions. Access for a second arrangement remains independent. Future meeting entry and reconnect must call [ObservationPolicy::allows](../app/Policies/ObservationPolicy.php) at the protected operation. The platform cannot eject an external viewer itself.

### Operational safeguards

- PostgreSQL orders access and participation writes with transaction-scoped advisory locks before row locks. The participation lock serializes unrelated writes too. Measure contention before a deployment with heavy write traffic. Unique indexes, version checks and immutable decision history protect the stored state.
- Pending requests and invitations expire after seven days. Sending to the same number is limited to three per day in the relevant guardian or group scope. Limits reduce guessing and harassment. The Family editor allows up to 20 selected learners. A group leader can remove unavailable memberships by reference without seeing a suspended member’s profile. A private concern is bound to the submitting membership, including after someone leaves and rejoins.
- The database queue commits with each change. Its encrypted jobs recheck the recipient and skip outdated requests. A deterministic notification ID absorbs retries. Previews contain only a localized event, and opening one visits a freshly authorized page. Sensitive audit references are excluded from the general administration history. No concern text or consent reasons belong in logs.
- Unaccepted invitations detach on account deletion. Protected relationship or participation history can prevent hard deletion. Review retention, deletion requests, safeguarding escalation, guardian identity verification and consent requirements with qualified human reviewers before a public rollout.
- Each flow works without AI. The assistant provides local guidance for participation pages and recognized participation questions. Private names, decisions and group content are excluded from automatic translation. Keep private details out of general chat. Sensitive language, including refusal and withdrawal, needs fluent-speaker review.

Try the [isolated scenarios](privileged-identities.md#try-the-participation-scenarios). See [family tests](../tests/Feature/Family), [authority, consent and concurrency tests](../tests/Feature/Participation) and [browser journeys](../tests/Browser/participation.mjs).

## Integrating later phases

1. Give each operation a policy and a query that applies the same record constraints. Filter before counts, search, pagination, downloads or serialization. Test a related actor, an unrelated actor, lost access and concurrent changes.
2. Keep media private by default. Scope the parent record before resolving the storage key. Check every download and preview. A signed URL needs an expiry and a revocation strategy. Qualification reviewers must have a released permission and current assignment. Exclude conflicts.
3. For discovery and request visibility, restrict results to published, eligible profiles and permitted audiences. Proposals require a distinct eligible tutor. Agreements and bookings must recheck parties, accepted rosters, consent, terms and state at the write boundary.
4. Reuse the guardian, group and observation checks for each protected operation. Obtain the required observation consent from every applicable person. Private messages and future channels require current participation, including on reconnect. A payer relationship alone gives no message access.
5. For educational files, verify ownership for submissions and current buyer entitlements for retrieval. Require independent publication decisions. For voluntary offers, verify the offer's approval and intended recipients. A free arrangement still requires consent.
6. For settlement, separate payer, approver, provider and beneficiary. Freeze agreed terms. Preserve [R1 through R6 and F01 through F12](decisions.md#pricing-and-escrow-design). Never expose a manual payment-completion permission, journal rewrite or arbitrary dispute release.
7. When relationships, scope or eligibility change, invalidate affected contexts in the same transaction. Recheck queued work and any future assistant tool against the current actor. Record only safe audit metadata. Include new labels and failures in every language.
