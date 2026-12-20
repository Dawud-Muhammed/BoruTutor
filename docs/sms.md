# Test authentication messages locally

BoruTutor uses [Laravel SMS Catcher](https://github.com/michal78/laravel-sms-catcher) v1.2.0. The development adapter captures simulated messages on this machine. It has no carrier connection.

## Enable the private inbox

1. Run `composer install` with the development dependencies. The lockfile includes the approved package.
2. Follow the [database setup](../README.md) and apply the forward migrations with `php artisan migrate`.
3. Use `APP_ENV=local` and `QUEUE_CONNECTION=database`. Keep the server on loopback. Never expose this inbox through a tunnel, proxy or shared development host.
4. Set `SMS_CATCHER_ENABLED=true` and a random `SMS_CATCHER_PASSWORD` of at least 24 characters in your private local `.env`. Use a password manager. Avoid shell history, URLs and screenshots. Alternatively, set the values temporarily in the shell that starts Laravel and its worker.

```bash
export SMS_CATCHER_ENABLED=true
read -rsp 'Local inbox password: ' SMS_CATCHER_PASSWORD
echo
export SMS_CATCHER_PASSWORD
php artisan config:clear
composer dev
```

`composer dev` includes the queue listener. For separate processes, give each shell the same environment. Start `php artisan serve --host=127.0.0.1 --port=8013`, `npm run dev` and `php artisan queue:work database --sleep=1` in separate terminals. Restart long-running workers after configuration changes.

Open [SMS Catcher](http://localhost:8013/sms-catcher) in a private browser window. Use HTTP Basic username `developer` and your local inbox password. Registration as a member grants no inbox permissions. All five package routes require a local application, loopback client, local host name and credentials, including the JSON feed and deletion routes. Laravel's web middleware also checks CSRF on changes.

- Start registration with a fictional Ethiopian number and a unique password. Refresh the inbox or enable **Auto-update**. Open the newest sign-up message for that number. Enter its code in the registration window that requested it.
- Sign out. Use **Forgot password** with the verified number. Only eligible members receive a password reset message. Follow the verification and reset screens in the same session, then sign in normally.
- In your profile, enter a new fictional number and your current password. Check the mobile change message for the replacement number. The original stays active until confirmation.
- For an existing email-only account, use the enrolment screen with the original credentials and any enrolled second factor. Confirm the enrolment message on the new number.

Each resend replaces the old challenge. A code works only for the matching purpose and browser flow. To test the language snapshot, request a code in Amharic, then switch to Afaan Oromoo before starting the worker. Open the exact message in the inbox. The list preview can cut off the code. The original message should be in Amharic. A permitted resend uses the new language. Check the recipient and purpose without copying codes into logs or screenshots.

[The browser suite](../README.md#browser-regression) verifies signup, existing-member enrolment, password recovery and number changes in English, Amharic, Afaan Oromo, Tigrinya, Somali and Afar. It uses only fictional accounts and an isolated encrypted inbox. The developer inbox controls come from SMS Catcher. The [message templates](../lang) belong to BoruTutor.The worker uses the locale saved on the request.

## Recover and clean up

If the dashboard returns 404, check the local environment, opt-in, password length, package installation and inbox name. Clear stale local configuration and restart Laravel and the worker. A 401 requires valid developer credentials. If a message is absent, verify that the worker and server use the same database, application key and inbox name.

```sh
php artisan sms:recover
php artisan queue:work database --stop-when-empty
```

The first command requeues up to 100 waiting messages, including work committed before the queue accepted a job. A worker claim lasts 60 seconds. Let an abandoned claim expire before recovery. For periodic recovery run `php artisan schedule:work`. The scheduled `sms:recover --stale` considers work untouched for at least two minutes. Duplicate jobs cannot claim a completed delivery. The inbox checks the delivery UUID before capture if a worker dies between capture and acknowledgement.

| Outcome                | Next step                                                                                                        |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------- |
| `pending` or `sending` | Check the database worker. Recover interrupted work as above.                                                    |
| `delivered`            | Open the matching message. This confirms local capture only.                                                     |
| `failed`               | The adapter was unavailable. Correct configuration and request a new code.                                       |
| `uncertain`            | Delivery could not be confirmed. Check the inbox or request a new code. No automatic resend of this code occurs. |
| `suppressed`           | The message was no longer eligible. Restart the flow if needed.                                                  |

Use **Delete** for one capture, **Clear inbox** for all messages in this inbox, or `php artisan sms:clear` in the same local environment. Clear captures after testing and close the private window. Clearing the inbox does not invalidate challenges or cancel pending work. Disable capture by unsetting the temporary variables or restoring `SMS_CATCHER_ENABLED=false` and restarting the processes.

`SMS_CATCHER_INBOX` defaults to `local`. Choose a separate name for isolated runs using 1–48 letters, digits, underscores or hyphens. This selects an encrypted file at `storage/app/sms-catcher/<name>/messages.enc` outside both the public web root and the local storage disk. The directory and file use modes 0700 and 0600. Git ignores the directory. Only switch inboxes after the assigned worker drains its jobs. Names separate files, while jobs follow the worker's database and configuration.

## How delivery works

`QueueChallengeSms` inserts one `sms_outbox_messages` row per challenge in the issuing transaction. After commit, Laravel queues `DeliverChallengeSms` with an encrypted reference. `SendChallengeSms` locks the member, challenge and delivery in that order. It checks eligibility, expiry, attempts and the code binding before committing the claim. It invokes `SmsSender` outside the transaction. Terminal outcomes erase the encrypted temporary code. The request UUID links outcomes to security events without message content.

Composer discovery for this package is disabled. `SmsServiceProvider` registers the package only under the local opt-in. `SmsCatcherSender` routes `AuthenticationSms` through Laravel's `sms` notification channel. The package intercepts `NotificationSending`, resolves the anonymous recipient and calls `toSms()`. `PrivateInbox` retains the package's dashboard and message formatting, adds writer locking, encrypts the file and replaces it atomically. A future approved sender must honour the same delivery ID on retries. Real SMS delivery remains unavailable.

Run `php artisan test --filter='OutboxTest|SmsCatcherTest'` with the [isolated test database](../README.md). The dashboard tests use an isolated local application with database access disabled, a temporary encryption key and a separate inbox.

## Mailpit

Mailpit captures email only. It does not receive verification or password reset codes. The configured Omarchy machine uses `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1` and `MAIL_PORT=1025`. Run `systemctl --user start borututor-mailpit.service`, open [Mailpit](http://127.0.0.1:8025), and stop it with `systemctl --user stop borututor-mailpit.service` when finished.
