# Try the four local workspaces

Use this demo to compare a Member, two Staff members, and a Platform Owner. All four sign in through Fortify. Each privileged account starts with a confirmed authenticator. Staff A starts without assignments. Staff B can view **Sample B** in Queue B. Only the demo database contains these fictional people and records.

If [the demo login](http://localhost:8015/login) is already available, skip preparation and run `bash scripts/access-demo.sh credentials` in a private terminal. When the temporary user service is active, stop it with `systemctl --user stop borututor-phase2-demo` before resetting data or running tests.

## Prepare the demo

**Preparing the demo resets `borututor_test`.** Stop any previous demo server first. Wait for PHPUnit, CI, and browser checks to finish. Those suites also rebuild the test database. They invalidate the demo. The development site at port 8013 uses a separate database.

Start the existing [BoruTutor PostgreSQL cluster](../README.md) on port 55433. Use a checkout with the private `.env.testing` file. Stop Vite before the build. From the repository root, run the following commands.

```bash
export DB_PORT=55433
npm run build
bash scripts/access-demo.sh prepare
bash scripts/access-demo.sh start
```

The script verifies the local PostgreSQL server, the `borututor_test` database and role, and the `public` schema. It then invokes the existing guarded test reset. The demo has a separate application key, session cookie, and private SMS inbox. It disables Google and uses the simulated assistant with an empty API key. No changes to either environment file are needed.

Leave the server running. In another private terminal, run the command below. Never paste the output into a report, log, or screenshot.

```bash
bash scripts/access-demo.sh credentials
```

Each line shows the name, mobile number, password, and current authenticator code where required. The final line gives the developer's demo inbox credentials. Only a terminal can display this list. Codes change every 30 seconds. If a code expires or has already been used, wait for the next interval and run the command again.

## Sign in separately

Use four separate browser profiles. Tabs in a single profile share a session. Browser cookies can also overlap between ports on the same host. Keep these profiles separate from the development site.

| Terminal label | Login                                 | Dashboard                                 | What to check                                                                             |
| -------------- | ------------------------------------- | ----------------------------------------- | ----------------------------------------------------------------------------------------- |
| Demo Member    | [Log in](http://localhost:8015/login) | [Member](http://localhost:8015/dashboard) | Profile and preferences. Opening [Roles](http://localhost:8015/owner/roles) is forbidden. |
| Staff A        | [Log in](http://localhost:8015/login) | [Staff](http://localhost:8015/dashboard)  | No review assignments yet.                                                                |
| Staff B        | [Log in](http://localhost:8015/login) | [Staff](http://localhost:8015/dashboard)  | [My reviews](http://localhost:8015/staff/reviews) lists only Sample B.                    |
| Platform Owner | [Log in](http://localhost:8015/login) | [Owner](http://localhost:8015/dashboard)  | Staff, roles, permissions, queues, and access history.                                    |

Enter the mobile number and password for each account. Enter the authenticator code after the password for Staff and the owner. The role controls what each Staff member can do. The assignment controls where the role applies.

## Grant, test, and revoke access

1. As the owner, open [Roles](http://localhost:8015/owner/roles). Select **Create role**. Enter a name such as **Queue A reviewer** and a short description.
2. Select **View assigned records** and **Request a record check**. Choose a reason, review the changes, and confirm. The [permission catalogue](http://localhost:8015/owner/permissions) explains the available capabilities.
3. Open [Staff accounts](http://localhost:8015/owner/staff). Choose **Staff A**, then **Assign role**. Choose the new role, **Queue**, and **A**. Confirm with a reason.
4. As Staff A, refresh the [dashboard](http://localhost:8015/dashboard). Open [My reviews](http://localhost:8015/staff/reviews) and select **Sample A**. Copy the record URL.
5. As Staff B, open that URL. The site should return a localized 404. Staff B retains access to Sample B.
6. As Staff A, ask the assistant for `navigation`. Look for the review destination. Select **Request review check**. Leave the record open. The demo server waits for you to run the worker.
7. As the owner, open Staff A's account. Select **Revoke assignment**. Confirm the reason. To remove just one permission from every assignment of a role, edit the role and deselect **Request a record check** instead.
8. As Staff A, retry the previously authorized action if the button is still visible. If the page already refreshed, open the copied URL again. After full revocation, the old record must be unavailable and the assistant's `navigation` response must omit reviews.
9. In the private terminal, drain the jobs. The worker checks current authority before handling the queued request.

    ```bash
    bash scripts/access-demo.sh work
    ```

10. As the owner, inspect [Access history](http://localhost:8015/owner/audit). Check the assignment change and the refused access. An access check cannot approve credentials, resolve disputes, or release money.
11. Open Staff A's account and select **Suspend**. Refresh the Staff A window. Select **Reactivate** as the owner, then sign in again as Staff A. Revoked assignments stay revoked.

## Try onboarding, preferences, and the assistant

- To invite a new fictional Staff member, use [Invite Staff](http://localhost:8015/owner/staff). Run `bash scripts/access-demo.sh work`. Read the latest message in [SMS Catcher](http://localhost:8015/sms-catcher). Open [Accept invitation](http://localhost:8015/staff-invitation) in a separate signed-out profile. The recipient chooses their own password and enrolls their own authenticator. The credentials command covers only the original four fixtures.
- Change the language using the language selector. Try Light, Dark, and System under [Appearance](http://localhost:8015/settings/appearance). Adjust text size or contrast in accessibility controls. Reload and check that the preferences persist.
- Send `navigation` to the assistant in each profile. Compare the authorized destinations before and after assignment changes. The provider is simulated. It cannot modify grants or execute administrative changes.
- For a persistent development owner at port 8013, follow [Set up a Platform Owner and invite Staff](privileged-identities.md). Demo credentials work only in the isolated demo.

Stop the demo server with Ctrl+C. To resume with the same test data, rerun `bash scripts/access-demo.sh start`. To reset the scenario after stopping the server, rerun `prepare`. It rotates the generated credentials and key in the ignored private directory `storage/app/access-demo`.

## Repeat the browser check

Stop the demo server. Set `PLAYWRIGHT_PATH` as described under [Browser regression](../README.md#browser-regression) if Node cannot resolve the installed Playwright package. Run this check on fresh fixtures because it changes assignments and suspends and reactivates Staff B.

```bash
bash scripts/access-demo.sh prepare
bash scripts/access-demo.sh browser
```

The check starts its own loopback server, signs in through four separate browser contexts, and stops the server on exit. Review the redacted evidence in `storage/app/phase1-screens/phase2`. Run `prepare` again before starting a fresh walkthrough.
