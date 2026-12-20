# Set up a Platform Owner and invite Staff

Use this procedure to add persistent accounts to the local development database. Use fictional mobile numbers with [SMS Catcher](sms.md). The local adapter simulates delivery. It cannot verify possession of a real phone.

All three categories use [the same login](http://localhost:8013/login). Registration and Google signup create Members. Neither the first signup nor the invitation flow promotes an existing account.

## Prepare the local server

Follow the [startup guide](../README.md) to start PostgreSQL and apply the forward migrations. On the configured machine, use port 55433 in each terminal. Verify that the database and role both identify `borututor`. Use the same local environment and private inbox settings for the server, worker, and bootstrap command.

If the development server and queue worker are already running the current code, leave them running. Otherwise start both from the project root.

```bash
export DB_PORT=55433
composer dev
```

Open [SMS Catcher](http://localhost:8013/sms-catcher) in a private window. Use the username `developer` and your private inbox password. See the [inbox setup and recovery instructions](sms.md) if this fails. Never share this password with Staff or expose the inbox outside loopback. The developer inbox can read verification messages for every local account.

## Create the initial owner

1. In a second terminal on the application host, run the interactive command.

    ```bash
    export DB_PORT=55433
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
export DB_PORT=55433
npm run build
php artisan test --filter='PrivilegedIdentityTest|ConcurrentBootstrapTest|ConcurrentInvitationTest|GoogleSignInTest|MobileMigrationTest'
```
