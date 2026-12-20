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

All operational routes require a recent password proof. Wrong categories receive 403. Missing and inaccessible individual records both yield 404. An open page can retain already rendered information until revalidation. It cannot authorize another request. Returning through browser history forces a fresh request. See [Staff authorization](access-control.md) and [assistant context](assistant.md#workspace-changes).

## Integrating later phases

1. Give each operation a policy and a query that applies the same record constraints. Filter before counts, search, pagination, downloads or serialization. Test a related actor, an unrelated actor, lost access and concurrent changes.
2. Keep media private by default. Scope the parent record before resolving the storage key. Check every download and preview. A signed URL needs an expiry and a revocation strategy. Qualification reviewers must have a released permission and current assignment. Exclude conflicts.
3. For discovery and request visibility, restrict results to published, eligible profiles and permitted audiences. Proposals require a distinct eligible tutor. Agreements and bookings must recheck parties, accepted rosters, consent, terms and state at the write boundary.
4. For guardians and groups, model acceptance and withdrawal separately for each relationship. Obtain the required observation consent from every applicable person. Private messages and future channels require current participation, including on reconnect. A payer relationship alone gives no message access.
5. For educational files, verify ownership for submissions and current buyer entitlements for retrieval. Require independent publication decisions. For voluntary offers, verify the offer's approval and intended recipients. A free arrangement still requires consent.
6. For settlement, separate payer, approver, provider and beneficiary. Freeze agreed terms. Preserve [R1 through R6 and F01 through F12](decisions.md#pricing-and-escrow-design). Never expose a manual payment-completion permission, journal rewrite or arbitrary dispute release.
7. When relationships, scope or eligibility change, invalidate affected contexts in the same transaction. Recheck queued work and any future assistant tool against the current actor. Record only safe audit metadata. Include new labels and failures in every language.
