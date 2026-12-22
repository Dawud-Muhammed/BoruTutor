# Set up a Platform Owner and invite Staff

For fictional examples use the [isolated demo](#explore-isolated-demonstration-accounts). The following procedure adds persistent accounts to the local development database. Use fictional mobile numbers with [SMS Catcher](sms.md). The local adapter simulates delivery. It cannot verify possession of a real phone.

All three categories use [the same login](http://localhost:8013/login). Registration and Google signup create Members. Neither the first signup nor the invitation flow promotes an existing account.

## Prepare the local server

Follow the [startup guide](../README.md) to start PostgreSQL and apply the forward migrations. Use the running cluster’s actual port. The default user service listens on 55432. For the alternative server only, export `DB_PORT=55433` in each shell. Verify that the database and role both identify `borututor`. Use the same local environment and private inbox settings for the server, worker, and bootstrap command.

If the development server and queue worker are already running the current code, leave them running. Otherwise start both from the project root.

```bash
composer dev
```

Open [SMS Catcher](http://localhost:8013/sms-catcher) in a private window. Use the username `developer` and your private inbox password. See the [inbox setup and recovery instructions](sms.md) if this fails. Never share this password with Staff or expose the inbox outside loopback. The developer inbox can read verification messages for every local account.

## Create the initial owner

1. In a second terminal on the application host, run the interactive command.

    ```bash
    php artisan borututor:bootstrap-owner
    ```

2. Enter a full name and an unused Ethiopian mobile number starting with `09` or `07`. Use a separate identity from any Member.
3. Enter and confirm a unique password at the hidden prompts. Include uppercase and lowercase letters, a number, and a special character. The minimum is eight characters. Store the password securely before proceeding.
4. Open the newest **Platform Owner** message in SMS Catcher. Enter the eight-digit code at the hidden terminal prompt. The default lifetime is ten minutes. A wrong code or an interrupted command requires a new attempt. Failed delivery creates no account.
5. Sign in at [Log in](http://localhost:8013/login) with the new number and password. Follow the enrollment steps below.

The command sends the proof directly through the configured SMS adapter. The code works once in that terminal process. After successful verification, a PostgreSQL transaction locks the bootstrap operation and checks for an existing owner again. A repeated command leaves that owner unchanged. Ownership transfer and further owner provisioning remain outside this workflow.

## Complete two-factor enrollment

Both the owner and each Staff member must complete enrollment before opening their workspace.

1. After signing in, open [Security](http://localhost:8013/settings/security) if the page has not opened automatically.
2. Select **Enable 2FA**. Scan the QR code in your authenticator app or enter the setup key. Keep the setup screen private.
3. Enter the current six-digit code from your authenticator. Select **Confirm**.
4. Select **View backup codes**. Store them securely away from your password and phone. A privileged password reset requires one of these codes.
5. Open [Dashboard](http://localhost:8013/dashboard). On subsequent sign-ins, enter a current authenticator code or a single unused backup code after the password.

Enrollment rotates the session and invalidates other sessions. The enrolling browser alone can fetch its setup key. Confirmed privileged accounts cannot show the key again, replace the factor, or disable it through account settings.

## Invite and activate a Staff member

1. As the Platform Owner, open [Staff accounts](http://localhost:8013/owner/staff). Select **Invite Staff**.
2. Enter the recipient's full name and an unused mobile number. A pending invitation reserves that number. If a Member already uses the number, choose a separate Staff identity.
3. To grant initial duties, choose an existing [role](http://localhost:8013/owner/roles) and one allowed queue or record. Leaving the role empty grants no review access.
4. Choose a reason. Review and confirm the invitation. Check that the new account shows **Pending**.
5. As the fictional recipient, open [Accept your staff invitation](http://localhost:8013/staff-invitation) in a separate signed-out browser profile. Use the 32-character code from the latest matching invitation in SMS Catcher. This message goes through the database queue.
6. Enter the invited number, paste the code, and set your own password. Select **Accept invitation**. The account now shows **Enrolling**.
7. Sign in and [complete two-factor enrollment](#complete-two-factor-enrollment). The account becomes **Active**. Check the [Staff dashboard](http://localhost:8013/dashboard) for the assigned duties.

The invitation expires after 30 minutes by default. `STAFF_INVITATION_MINUTES` accepts 1 through 1440. The existing mobile settings control failed attempts and resend delay. The defaults allow five attempts and require a 60-second delay before a resend.

## Replace or withdraw an invitation

Open the person's entry under [Staff accounts](http://localhost:8013/owner/staff). Select **Resend invitation** to issue a fresh code. The previous code stops working immediately, including after expiry or exhausted attempts. Select **Cancel invitation** to withdraw it permanently, revoke pending grants, and release the number. An accepted invitation cannot be replayed.

## Suspend or restore access

Open an active or enrolling Staff account. Select **Suspend**, choose a reason, and confirm. Existing sessions end and outstanding challenges stop working. Inspect the change in [Access history](http://localhost:8013/owner/audit).

Suspension preserves assignments. Revoke any assignments that should end permanently before reactivation. Select **Reactivate** to allow a fresh sign-in. Revoked grants, used invitations, and old sessions stay invalid. A person who still needs two-factor enrollment must complete it first.

## Recover a privileged account

Use [Forgot password](http://localhost:8013/forgot-password) after enrollment. Verify the mobile number, enter one unused backup code, and set the new password. Sign in again with the authenticator or another unused backup code. A password reset ends existing sessions and retains the enrolled factor.

Before enrollment there are no backup codes. Keep the initial password secure. Losing all backup codes and the authenticator requires a separate identity recovery process that Phase 2 does not provide. Rerunning bootstrap cannot reset an existing owner.

Privileged accounts use mobile login without persistent **Remember me** sessions. They cannot use Google or passkeys, change the verified number, or delete their account through ordinary settings. Member sign-in and recovery options remain available. Owner and Staff operational pages require a password proof within the last 15 minutes. If prompted, confirm your password and reopen the operation. A rejected change must be submitted again.

## Check the lifecycle

Run these tests only with the isolated `borututor_test` database and role. Wait for other database-resetting suites to finish first. Build the current frontend so the new Inertia pages are in the Vite manifest.

```bash
npm run build
php artisan test --filter='PrivilegedIdentityTest|ConcurrentBootstrapTest|ConcurrentInvitationTest|GoogleSignInTest|MobileMigrationTest'
```

## Explore isolated demonstration accounts

Only use this opt-in workflow with the **disposable local test database**. The ordinary `php artisan db:seed` synchronizes permission definitions, reference values, queues and missing initial website content. It never creates demonstration identities. Real Owner onboarding and Staff invitations retain their verification and enrollment requirements.

Use an existing PostgreSQL service and a prepared `.env.testing` with its own key, password and `borututor_test` database and role. Follow the [test setup](../README.md) for the required extensions and frontend build. Run the commands from the repository root with no active PHPUnit suite, test web server, Vite or test worker. Leave the development services on port 8013 running. The isolated data is temporary. Database-resetting tests can erase it. After a reset, run the full catalogue again, reread the private account file and enroll the new test authenticator keys. Previously generated credentials apply only to the original records.

The [launcher](../tests/Browser/demo.sh) supplies the isolated configuration for `php artisan borututor:demo-seed`. It uses the test database on loopback, the database queue, local private media, simulated AI, array mail and no live Google sign-in or SMS. Each command checks the environment and connected PostgreSQL identity before any writes. The catalogue alone requires no connection. No cloud account, paid service or additional package is needed.

```bash
bash tests/Browser/demo.sh --list
bash tests/Browser/demo.sh --prepare
bash tests/Browser/demo.sh --dry-run
bash tests/Browser/demo.sh --apply
bash tests/Browser/demo.sh --serve
```

`--prepare` checks the target and runs pending **forward test migrations**. Skip it on an up-to-date test database. `--serve` applies the examples, starts a temporary loopback server and a worker for the `demo` queue, then stops both on Ctrl+C. To use a different running PostgreSQL port, export `DB_PORT` before these commands. For a new private storage location, set `BORUTUTOR_DEMO_DIR` to an absolute, owner-only directory outside the project before the first run. Keep using the same directory for the life of that test dataset.

### Sign in

1. Open the private `~/.local/share/borututor/test-demo/accounts.json` file on the development machine. An explicit `BORUTUTOR_DEMO_DIR` replaces the parent directory. Its mode is 0700 and the file mode is 0600. Keep the whole directory out of source control, screenshots, chat, shared drives and web roots. It contains locally usable credentials.
2. Choose a scenario key from the table. Enter its generated `mobile` and `password` at [the temporary sign-in page](http://localhost:8014/login). These are synthetic test identities. Never contact the generated numbers.
3. For `owner` and Staff, add the generated `secret` as a time-based key in a local authenticator app. Enter the current six-digit code at the normal second-factor challenge. The isolated fixtures start enrolled using the existing test factory. Neither normal sign-in nor privileged session checks are disabled.
4. Open a separate browser profile for each simultaneous sign-in. Explore [Owner content](http://localhost:8014/owner/content), [Member profiles](http://localhost:8014/profile), [tutor profiles](http://localhost:8014/profile/tutor) or [Staff verification](http://localhost:8014/staff/verifications) as the corresponding account. Try the same private review URL as a different role.

| Scenario keys                                       | What to explore                                                                                                                                                                  |
| --------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `owner`                                             | The separate Platform Owner workspace, CMS, branding, role administration and audit history.                                                                                     |
| `member`, `no-profile`, `basic-draft`               | Verified mobile sign-in, a blank profile and an incomplete introduction.                                                                                                         |
| `basic-pending`, `basic-approved`, `basic-rejected` | The basic profile queue, approval and feedback.                                                                                                                                  |
| `aspiring`, `tutor-draft`, `tutor-pending`          | Starting a tutor profile, supplying evidence and waiting for a reviewer.                                                                                                         |
| `online`, `in-person`, `hybrid`                     | Published physics, biology and multi-subject tutors. Compare nationwide lessons, Bahir Dar sessions, grade pairs, hourly ETB rates, availability, captions and classroom access. |
| `tutor-private`, `tutor-revoked`                    | Approved credentials with a private profile, or withdrawn approval and automatic removal from public view.                                                                       |
| `tutor-rejected`, `tutor-resubmitted`               | Fictional supporting evidence and a replacement awaiting a fresh decision.                                                                                                       |
| `basic-reviewer`, `tutor-reviewer`                  | Separate scoped review queues. Only the credential reviewer can open the fictional submissions’ protected documents.                                                             |
| `staff`, `other-reviewer`, `revoked-staff`          | No grant, queue A only and a revoked assignment.                                                                                                                                 |

### Try the hiring scenarios

Use the full isolated catalogue above. With an empty test database this gives 24 public requests, a draft, a private direct request, a closed case and a previous selection. A second `--apply` preserves existing decisions. The [request seeder](../database/seeders/Demo/DemoRequests.php) checks the original demo rosters and skips creation if their authority has changed. Keep the private accounts file outside the repository. The scenarios below change the test data.

1. As a visitor, open [Find work](http://localhost:8014/find-work). Filter for Mathematics in Grade 10 and inspect the first online request. Only the proposal count is public.
2. Sign in as `hana` and open [Tutoring requests](http://localhost:8014/requests). Compare the two offers for Grade 10 Mathematics. Selam's revised ETB 400 hourly rate comes to ETB 600 for 90 minutes. The other offer covers that session for ETB 550. Check the shortlist and previous counteroffer.
3. In separate browser profiles sign in as `hybrid` and `math-01`. Each can see their own proposal. Try `math-02` to respond to a pending invitation. In Hana's workspace, select a current tutor proposal and check the agreement-pending state. Open the same request in two tabs before confirming to see how a stale choice is handled. Use the [automated overlap check](../tests/Browser/competing-selection.mjs) for actual concurrent submissions.
4. Inspect **Private algebra support** as Hana and Selam. Search the public catalogue as a visitor to verify its absence. Start a new private request from a tutor profile, or invite a tutor to a compatible public request.
5. Use `guardian` for a linked learner and the mixed-grade family. Check the customer and payer shown for each. Use `sami` for the four-person Physics group in Bahir Dar. Compare the local proposals and check the communication requirement. An ordinary participant cannot act for the leader.

On a fresh catalogue, **Grade 10 Mathematics** offers Monday or Wednesday afternoon for one lesson. **Grade 9 English** has different Tuesday and Thursday times. **Grade 11 Biology** leaves the timing flexible. **Reaction rates** includes longer Amharic text. Try a search for `NoMatchingTopic` to inspect the empty state. Use `local-12` to start with 150% text, high contrast, reduced motion and the Ethiopian calendar. A repeat run keeps the member’s changes.

### Try the agreement scenarios

Use the same launcher, private directory and sign-in steps above. Begin with a fresh isolated catalogue before changing the family, group, tutor or Owner settings. The optional examples add 21 hires to the ordinary selection. They need an unconfigured test policy, conditions and Selam's destination. A prepared catalogue keeps later decisions when reapplied.

```bash
bash tests/Browser/demo.sh --list
bash tests/Browser/demo.sh --prepare
bash tests/Browser/demo.sh --dry-run --agreements
bash tests/Browser/demo.sh --apply --agreements
bash tests/Browser/demo.sh --serve --agreements
```

1. Sign in as `hana` and `hybrid` (Selam) in separate browser profiles. Open [Agreements](http://localhost:8014/agreements) and find **B-17**. Review both lessons and accept once in each profile. The fictional 5% example splits ETB 800 into ETB 40 commission and ETB 760 tutor net. Check both times and the reservation-pending message.
2. Open **Revision practice** twice as Hana. Leave one confirmation open at ETB 800. Accept in the other tab. As Selam, propose ETB 900 and allocate ETB 600 to the second lesson. Confirm the old tab, check the difference, then accept revision two separately in each profile. Look back at revision one.
3. Start **Hourly algebra** through the selected offer. At ETB 400 per hour, 90 minutes cost ETB 600. `guardian` (Almaz) is the proposed payer. Hana decides. Use Almaz for **Family practice** and `sami` for **Group physics**. Compare the roster price and explicit per-person option. Try **Support practice** to share and revoke specific arrangements.
4. Check **Volunteer lesson**, **Replacement example** and **Review support**. The ordinary **Quadratic graphs** selection has no configured destination. Change the fictional destination as Selam and inspect **Wallet change**. Finally, change the sample rate as `owner` and compare a new quote with accepted B-17. Use only fictional terms and destinations.

**Monthly mathematics** starts with a selected offer for Hana and Selam. From a new catalogue, try a monthly arrangement in the Gregorian calendar for 1–28 February 2027, Mondays and Wednesdays from 16:00 to 18:00 in Ethiopia. Review the eight dates, exclude Wednesday 10 February and restore it. Once February 2027 is in the past, choose a future month and review the resulting dates. The example leaves submission and acceptance to the two participants.

Stop the demonstration with Ctrl+C. Run `bash tests/Browser/demo.sh --test-agreements` and `bash tests/Browser/demo.sh --test-agreements-disabled` separately against fresh, prepared test databases, with the local Playwright path configured. Each run changes the test records. The first uses simulated AI and the second disables AI.

### Try the booking scenarios

Use a fresh disposable test catalogue and the private sign-in file described above. The optional [booking examples](../database/seeders/Demo/DemoBookings.php) load the agreement prerequisites, extend two fictional tutors’ hours and add a five-person group. They use the week beginning next Monday in Addis Ababa. The launcher prints the date on first application. All credits and voluntary approvals are simulated. No money moves.

```bash
bash tests/Browser/demo.sh --list
bash tests/Browser/demo.sh --prepare
bash tests/Browser/demo.sh --dry-run --bookings
bash tests/Browser/demo.sh --apply --bookings
bash tests/Browser/demo.sh --serve --bookings
```

Open [Bookings](http://localhost:8014/bookings) and navigate to next week. Use [Agreements](http://localhost:8014/agreements) for lessons awaiting reservation. Keep each account in a separate browser profile.

1. As `hybrid` (Selam), propose moving **Tuesday algebra** from 09:00 to Wednesday at 14:00. As `ruth`, reserve **Wednesday algebra**. As `hana`, accept the proposed change. Both the original Tuesday lesson and Ruth’s Wednesday reservation should survive.
2. As `hana`, reserve **Individual mathematics**. At ETB 400 per hour, Wednesday’s 90 minutes cost ETB 600. Check the pending payment state. As `guardian` (Almaz), compare payer access on this lesson with customer access on **Family equations**. Reserve the family session starting immediately after Tuesday algebra at 10:00.
3. As `sami`, try **Five physics learners**. Someone already has a lesson. As `kebede`, cancel **Simultaneous equations** with a reason. Try the group reservation again. Inspect it as a learner. **Physics workshop** also has a proposed change to a time another learner has since reserved.
4. Compare **B-17 weekly lessons** and **Separate lessons** as `hana`. The former covers ETB 300 and ETB 500 together. The latter splits them. Inspect **Free mathematics** and **Revised plan**. As `ruth`, compare **Renewal example**, **Expiry example** and **Late result**. Request cancellation of **Funded example** to trigger review.
5. Most test holds last 60 minutes. **Deadline practice** for `liya` has five minutes from seeding. With the demo running, use `bash tests/Browser/demo.sh --expire` from another terminal to release due holds. As `abel`, reserve **Next in line**. A second expiry command should leave the new reservation intact.

Stop the demo with Ctrl+C. Reapplying keeps all decisions and deadlines, even after the example dates pass. To recreate upcoming examples **only when all disposable test records can be discarded**, stop the test server and its workers. Run `php artisan test --filter=test_required_extensions_survive_a_database_refresh` to rebuild the guarded `borututor_test` schema and verify extensions. Repeat the launcher steps above. For Playwright, use `--test-bookings` or `--test-bookings-disabled` instead of `--serve --bookings` against fresh, separate runs with the [browser prerequisites](../README.md#browser-regression).

### Try private messages and notices

Use the same disposable test database, media directory and [private sign-in instructions](#sign-in). The [messaging examples](../database/seeders/Demo/DemoMessaging.php) include the agreement and booking catalogue. They add two study groups and their own simulated confirmations. The ordinary development database and website stay separate. Use different browser profiles for each person.

```bash
bash tests/Browser/demo.sh --list
bash tests/Browser/demo.sh --prepare
bash tests/Browser/demo.sh --dry-run --messaging
bash tests/Browser/demo.sh --apply --messaging
bash tests/Browser/demo.sh --serve --messaging
```

This starts the isolated HTTP demo and its database queue worker. Open [Messages](http://localhost:8014/messages). To try live delivery, stop this demo with Ctrl+C and run the following command from the project root.

```bash
bash tests/Browser/demo.sh --serve --messaging --live
```

The launcher generates temporary Reverb credentials and listens for WebSockets on loopback port 8087. Open the site with **localhost** so the browser origin matches the allowed host. Ctrl+C stops the temporary web server, Reverb and the worker. Reapplying the catalogue preserves decisions, including removals and unread state.

1. Sign in as `liya` and open **Physics study circle**. Download the tutor’s distance graph. Keep the tab open. As `sami`, open **Study groups**, choose **Motion and energy** and remove Liya. As `hybrid` (Selam), send a new exercise to the circle. Check the conversation as `hana` and check that Liya has lost access. Files already downloaded remain on the recipient’s device. This example changes the roster and requires review of the earlier booking. Remaining original members keep their conversation.
2. As `ruth`, open **Funded example** and take the tab offline. Ask Selam to send two exercises. Reconnect, then open a message notice in [Notifications](http://localhost:8014/notifications) in another tab. Check both tabs and use the conversation’s read control. In notification preferences, switch message alerts off and compare the conversation with the inbox after the next exercise. Ruth starts with optional marketplace alerts off.
3. As `hana`, compare the invitation to `math-02` with the two separate proposals from `hybrid` and `math-01` under **Grade 10 Mathematics**. Compare **Free mathematics** with **Tuesday algebra**. Only the first has a confirmed lesson conversation.
4. As `guardian` (Almaz), open **Family study plan**. Hana’s individual **Geometry revision** conversation stays private even though Almaz is the payer. As `abel`, check the separate **Motion practice** example. Abel was removed from **Practice group** and cannot retrieve its worksheet.

To run the [browser checks](../tests/Browser/messaging.mjs), stop the interactive demo first. Use the [Playwright prerequisites](../README.md#browser-regression) with separate, freshly prepared disposable catalogues for each run. `bash tests/Browser/demo.sh --test-messaging` starts temporary Reverb and controls worker delivery during removal, replay, rollback, disconnection and recovery. `bash tests/Browser/demo.sh --test-messaging-disabled` checks the HTTP interface at 320 pixels with enlarged text and AI disabled. These runs send fictional messages and change test account preferences. They do not reset a used catalogue.

### Try the participation scenarios

The full catalogue has 58 fictional accounts, including the original 22 and eight participation examples. See the [discovery examples](../README.md#try-tutor-discovery-in-isolation). Selecting `--scenario=guardian` brings in the connected family, classmates, the pending profile, the hybrid tutor and required reviewers. Use separate browser profiles for concurrent sign-ins. A second `--apply` preserves decisions already made. The normal application on port 8013 never receives these examples.

| Key                                       | Walkthrough on [localhost:8014](http://localhost:8014/login)                                                                                                                                                                                                                                                                                                                           |
| ----------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `guardian`, `hana`                        | Open **Family and guardians** as Almaz. Select Hana and reopen the individual draft. Almaz offers to pay. Hana approves or disputes. Open the family draft to compare three learners.                                                                                                                                                                                                  |
| `guardian`, `member`                      | Enter the generated number for `member`. As Feven, review Almaz's name and accept or decline. After acceptance, refresh both pages and revoke from either side. Reload the earlier learner selection to check denial.                                                                                                                                                                  |
| `ruth`, `kebede`, `second-guardian`       | Ruth has an outstanding request from Almaz and an independent link to Berhanu. Kebede's former link is revoked.                                                                                                                                                                                                                                                                        |
| `guardian`, `hana`, `liya`, `abel`        | Start a new plan, select the three linked learners, choose different grades and subjects, select a teaching language and format, then name the payer and customer separately. Review, save and reopen the draft.                                                                                                                                                                       |
| `sami`, `hana`, `liya`, `abel`            | Sami leads the physics circle. Only accepted members appear. Compare the leader's controls with Liya's private concern form. Members can leave. The leader can remove a participant or archive the group.                                                                                                                                                                              |
| `sami`, `ruth`, `kebede`, `basic-pending` | Ruth's group invitation is pending and Kebede declined. Create a different group, invite two approved classmates, accept one and decline one. A pending basic profile cannot join.                                                                                                                                                                                                     |
| `guardian`, `hana`, `hybrid`              | In **Observation requests**, pick the individual example with no request. Note its number. Ask as Almaz, allow as Hana, and check that the request is still waiting. Allow as Selam, the tutor. Reload as Almaz, then withdraw as Hana. Check the tutor's notifications, Hana's retained place and the other approved arrangement. Other examples already show refusal and withdrawal. |

The observation decisions, records and notifications are real application operations. Only the underlying tutoring arrangements are fixtures. They involve no teaching, money movement or meeting links. A normal newly prepared plan has no live observation context until a later agreement integration.

For browser verification use `--test-participation` or `--test-participation-disabled` instead of `--serve` after `--prepare`. Each exercise consumes its own initial decisions and needs a freshly initialized disposable test database. The second mode runs keyboard journeys with AI off, high contrast, reduced motion and 200% text. It throttles the connection for withdrawal and opens the host notice with an emulated tap. Stop any running test server first. The regular [browser runner](../README.md#browser-regression) rebuilds the test schema and discards prior test data, including demo edits.

### Select, repeat or remove examples

```bash
bash tests/Browser/demo.sh --dry-run --scenario=hybrid --scenario=basic-pending
bash tests/Browser/demo.sh --apply --scenario=hybrid --scenario=basic-pending
bash tests/Browser/demo.sh --serve --scenario=hybrid --scenario=basic-pending
```

Selecting a reviewed example automatically includes the required reviewers and Owner. Omitting `--scenario` loads the entire catalogue on `--apply` or `--serve`. Running it again keeps existing examples and subsequent edits. The dry run identifies entries to keep or add. Random credentials are bound to account IDs, test key and password hashes. A mismatch or a different Owner stops the operation. Inspect the isolated records and restore the original private file if necessary. No unrelated account is adopted, reset or promoted.

```bash
bash tests/Browser/demo.sh --remove --scenario=no-profile
```

Removal requires explicit names. It only accepts untouched `member`, `no-profile` and `staff` examples without links, authentication history or review records. It leaves edited, privileged review, media and audit records in place. There is no bulk cleanup command. Keep the private directory while any of its records remain in use. Once a later test suite has discarded the dataset, its old local files can be retired separately after checking that they are no longer needed.

The [PHP checks](../tests/Feature/DemoSeederTest.php) exercise the guards, retained data, domain decisions, scopes and retry behaviour. On a freshly prepared isolated database, run `bash tests/Browser/demo.sh --test` with the [browser regression prerequisites](../README.md#browser-regression) to check six sign-ins through the normal browser flow. This uses the full set of examples and stops its temporary processes on exit. Run separately from destructive tests.

When extending the [catalogue](../database/seeders/Demo/DemoScenarios.php), add a scenario only after the corresponding domain exists. Keep fixture identity generation inside the guarded optional seeder. Reuse the domain Actions for lifecycle transitions, document prerequisites and test repeat execution, denied access and side effects. Extend removal checks before supporting new dependent records.
