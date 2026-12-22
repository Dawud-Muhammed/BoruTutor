# Accessibility and display

BoruTutor targets [WCAG 2.2 levels A and AA](https://www.w3.org/TR/WCAG22/). Guests and members can open **Accessibility** beside the language and theme controls in the header or mobile menu. Members can also open **Settings → Appearance**. These controls work independently of AI, payment, microphone access and disability disclosure.

## Screen audit

These checks come from source review. Use fictional accounts. Record browser and assistive technology results separately.

| Screen or component                                | Reproduction steps                                                              | Impact                                                       | Correction to check                                                                                                    |
| -------------------------------------------------- | ------------------------------------------------------------------------------- | ------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------- |
| Welcome and public header                          | Press Tab, then Enter. Open registration and go Back.                           | Repeated navigation hides page changes.                      | Put the skip link first. Focus the new heading or main content. Hide decorative art from screen readers.               |
| Mobile menu and account dropdown                   | Enlarge text, open each menu and press Escape.                                  | Clipped choices or lost focus block navigation.              | Allow scrolling, include the visible name in the trigger label and restore focus.                                      |
| Language and theme menus                           | Press Enter, move with arrows, select and reopen.                               | Icons alone hide the current choice.                         | Mark checked items and label each language in its own language.                                                        |
| Login and existing member enrollment               | Autofill credentials, switch second factor and submit invalid input.            | Missed errors prevent sign-in.                               | Label the optional factor. Focus the first invalid field in the submitted form.                                        |
| Registration                                       | Enter mismatched passwords.                                                     | Colour alone obscures requirements.                          | Show strength, requirements and match in words.                                                                        |
| Google sign-in                                     | Cancel pending registration in Dark mode.                                       | Primary blue on muted dark gives only 2.94 to 1 contrast.    | Use the shared link colour for cancellation.                                                                           |
| Mobile verification and SMS recovery               | Paste a spaced code. Request another after the wait.                            | A spoken countdown interrupts entry.                         | Use one labelled input with autofill. Announce resend availability once and refocus the code field.                    |
| Password recovery, reset and identity confirmation | Try a wrong number or rejected password.                                        | Members can get stuck.                                       | Offer restart or cancellation and password manager support. Preserve expiry and attempt limits.                        |
| Dashboard and settings                             | Open a card, switch sections and go Back.                                       | Repeated headings obscure the destination.                   | Give pages distinct titles, name navigation landmarks and mark the current section.                                    |
| Profile and mobile replacement                     | Submit an empty name, then an invalid new number.                               | Errors can point to another form.                            | Associate each hint and error with its input. Distinguish verified and proposed numbers.                               |
| Security and account deletion                      | Open and cancel the session revocation, Google disconnect and deletion dialogs. | Accidental submission can remove access.                     | Explain consequences, require confirmation and retain password checks.                                                 |
| Two-factor setup and login                         | Enroll without scanning the image. Try a backup code.                           | Camera dependence blocks setup.                              | Offer a labelled setup key, copy button and backup entry option.                                                       |
| Backup codes and passkeys                          | Reveal and replace codes. Add, cancel and remove a named key.                   | Unclear changes risk lockout.                                | Expose expanded state, warn before replacement, identify the key and focus a surviving control.                        |
| Appearance and dialogs                             | Set 200% text, cycle Tab and Shift+Tab, reset and press Escape.                 | Controls can move offscreen.                                 | Contain focus, allow vertical scrolling and keep reset reachable.                                                      |
| Loading, notifications and offline states          | Submit twice, disconnect and retry after reconnecting.                          | A spinner or sound alone leaves the outcome unclear.         | Disable repeat submissions, expose busy state and give one localized message per outcome.                              |
| Error pages                                        | Request a missing route directly.                                               | Failed scripts can hide recovery steps.                      | Render the status, heading, guidance and Home link in Blade.                                                           |
| Local AI consent                                   | Open the consent dialog with Enter. Read the terms and press Escape.            | Accidental consent can send data externally.                 | Start focus on the heading. Move it to the live indicator after activation and back to the trigger after deactivation. |
| Assistant                                          | Ask a question, stop a reply and retry a failed request.                        | Speech can repeat every token or lose the final answer.      | Announce progress and a screened answer once. Distinguish the current provider and the source of each reply.           |
| Display proposals                                  | Ask to enlarge text. Cancel first, then request the change again and confirm.   | A setting can change before a reader understands the effect. | Name the proposed value, require confirmation and announce the saved result.                                           |
| Translation examples                               | Switch languages. Compare **View original** and **Show translation**.           | Readers can mistake old results for current text.            | Label each article's status. Expose the displayed text's language. Preserve the original on failure.                   |

## Public pages and publishing

- On the homepage, skip to the main region. Type a subject, move with the arrow keys, select with Enter and change the service area. Check that the status announces availability and that a popular subject leaves the chosen area in place. Escape closes suggestions and menus.
- At 320 CSS pixels, repeat with text enlargement, increased spacing and reduced motion. Check that long labels wrap, the form precedes the decorative artwork and the FAQ summaries toggle from the keyboard.
- With an isolated Owner, save a draft, check its preview language, compare it with the live text and cancel a publication. Verify focus returns to the trigger. Open the same draft twice and check the older tab keeps its text when the server refuses a stale save.
- In the commission calculator, check that the result receives focus and states the total, rate, version, rounding, commission and net in text. Confirm an invalid rate hides the publication action.

### Branding and translation review

Use an isolated Owner account, fictional artwork and the [simulated website translation examples](ai.md#private-website-translations). Repeat with a keyboard, a screen reader and a touch device. Keep unpublished materials out of recordings.

1. Expand **Branding**. Check that the asset selector, file input, permitted formats and size limits are announced. Select an invalid file and locate the error. Choose a valid image. Position and zoom it using the sliders with arrow keys and again by tapping. Check that the task can be completed without dragging. Cancel once, then save privately. Check progress, completion feedback and the light and dark previews.
2. In each language, provide a short description for a meaningful illustration. Leave decorative images and logos that repeat the adjacent name with empty alternative text. Verify the home link still has the visible site name. Listen for duplicate announcements and check that useful information remains available if the image fails to load.
3. Keep the interface in Amharic while editing English. Expand **Translations**, select Somali and inspect **Compare and review**. Check the selected language, revision, missing or outdated state and the pronunciation of each passage. The source, public text, draft and suggestion need distinct labels even when the columns stack at 320 CSS pixels.
4. Choose multiple target languages and a subset of changed fields. Open the confirmation, check the selected names and English text, press Escape and verify focus returns. Confirm the simulated request. Listen for progress and failure feedback. Retry a failed field and confirm successful fields remain available. Apply a suggestion, then edit or explicitly keep it. Check that focus reaches the review status and that the status is clear without colour.
5. Preview a saved edition and return to the editor. Open **Publish selected languages**, check the before and after text and cancel. Check the same focus behavior in history and restoration dialogs. Review warnings about excluded languages, affected drafts and branding before confirming any operation.

The [CMS browser journey](../tests/Browser/cms.mjs) runs under the guarded browser runner's `cms` option. It inspects the Chromium accessibility tree in all six interface languages and checks reflow in three themes, including a separate 320-pixel check with enlarged English text. Treat these as automated checks. Human verification of spoken output, language switching, touch controls and the full keyboard journey remains pending.

## Shared behavior

[AppLayout](../resources/js/layouts/app-layout.tsx) owns the main landmark. [Navigation focus](../resources/js/hooks/use-navigation-focus.ts) follows path changes. Keep focus in place for filters and other updates on the same path. Use links for destinations and buttons for actions. Support Enter on links and Enter or Space on buttons. Keep focus visible above panels and the on-screen keyboard. Aim for 44 by 44 CSS pixel targets. Provide a single-pointer alternative to gestures.

Reuse [FormField](../resources/js/components/shared/form-field.tsx) for labels, descriptions and errors. Keep safe input after failures. Use polite status text for progress and alerts for errors. Announce meaningful changes once. Keep individual keystrokes, countdown ticks and streamed tokens out of live regions.

### Appearance and privacy

[The initial page head](../resources/views/display-head.blade.php) applies the palette and text size before the app loads. [AppearanceProvider](../resources/js/hooks/use-appearance.tsx) previews changes immediately. System follows the device's colour scheme. Light and Dark keep the selected palette. Choose text sizes from 100% to 200% in 25 percentage point steps. Five switches increase contrast, reduce motion, add spacing, underline links and simplify decoration. **Restore defaults** selects System, sets text to 100% and clears the switches.

[DisplayPreferences](../app/Data/DisplayPreferences.php) defines valid values. Guest changes stay encrypted in the session. A legacy appearance cookie supplies a guest fallback. Members use encrypted account storage. `PATCH /preferences` checks the active account against the tab's scope. [The update action](../app/Actions/Preferences/UpdateDisplayPreferences.php) merges changes under a lock for members. Failed saves restore the previous choice. Signing in loads the member's own settings.

Keep saved preferences out of public profiles, search, analytics and AI requests. If you ask the live assistant to change a setting, OpenAI receives that request. Laravel resolves the next text size locally. The assistant can propose a change for a member. Only the member's confirmation saves it. Use the header controls to change settings without sending a message.

### Design tokens

[The stylesheet](../resources/css/app.css) maps white `#FFFFFF`, electric blue `#1455FF` and terracotta `#B83E1B` to semantic colours. Use `bg-card` with `text-foreground`, `bg-primary` with `text-primary-foreground`, and `text-link` for links. Reuse input, focus ring, overlay, warning, success, assistant and translation tokens. Preserve forced colours, increased contrast and reduced motion. Pair colour with a label, icon or border.

[Workspace styles](../resources/css/workspace.css) use Outfit and Noto Sans Ethiopic. Reading, editing and message surfaces are opaque. Menus have a solid fallback for simplified mode, higher contrast and browsers without backdrop blur. On smaller screens the administrative table keeps its column headers for assistive technology and repeats each column name beside the value for sighted readers.

### Motion and focus

[Shared motion rules](../resources/css/motion.css) set feedback to 100 ms, presses to 120 ms, selection and menus to 180 ms, page entrances to 220 ms and dialogs and sheets to 260 ms. Exits take 140 ms. Apply `.motion-select` to state controls and `.motion-card` to interactive surfaces. Use `.motion-enter` for newly mounted content. Keep authoritative prices and counts readable throughout an update. Never retain an outgoing copy of a private page for animation.

- Turn on reduced motion at the operating system level, then through Accessibility. Repeat with simplified display. Check that pressing a button, changing pages, opening a menu and jumping to the latest message work immediately. The current page remains marked with text and a rail indicator.
- Test the mobile menu, confirmation dialog and assistant with Tab, Shift+Tab and Escape. Verify focus returns after dismissal. At normal zoom, the [dialog viewport hook](../resources/js/hooks/use-dialog-viewport.ts) fits dialogs and sheets to the space above the virtual keyboard when the browser reports its bounds. Repeat on a phone and test pinch zoom separately. If a permission changes, check that the old content and actions disappear when the server denies access.
- Change languages during validation. Check that the labels stay attached to the same inputs and the first invalid field is visible. Try again with enlarged text and extra spacing.

## Profile and account checks

The browser runner's `features` suite checks these operations with the assistant disabled. Repeat them on a physical device with a keyboard and screen reader.

- Choose a photo. Tab through zoom and position, use the arrow keys, rotate, reset and save. Check progress, error recovery and focus after cancel. Confirm removal and listen for the return to initials.
- Change calendars independently of language. Check typed dates, month navigation, the last day of Pagumen and the announced equivalent date. Try a sixth day in a short year.
- Open the bell by keyboard. Check the accessible unread count, retry on failure, focus return on Escape, opening a notice and marking all read.
- Toggle a support choice with Space. Check the skip link preserves unsaved choices. Save and check persistence after a reload.

## Messages and notification checks

Use the [messaging scenarios](privileged-identities.md#try-private-messages-and-notices) with a keyboard and screen reader. Repeat with enlarged text and the phone keyboard open.

1. Choose a conversation. On narrow screens use **Conversations** to return to the list. Check the sender, date, local time and read state in the focusable history.
2. Scroll up and load earlier messages. While the page loads, have another member send a message. Check that **New messages available** appears, leaves focus and reading position alone, and returns focus to history when activated. Near the bottom, verify that replies follow the latest message. Reconnect and listen for duplicate announcements.
3. Send an empty draft and check that focus returns to the text area. Change language, attach several files, check the file count and progress, remove a file and retry. Check that the assistant launcher and keyboard leave the controls usable. Have the group leader remove the participant and check that focus reaches the access alert.
4. Open the bell, go to the full history, filter unread notices and toggle a preference with Space. Compare the bell and conversation counts after reading a single notice and then marking messages read.

The [browser journey](../tests/Browser/messaging.mjs) checks Chromium layout and semantics. Spoken feedback, touch targets and virtual keyboards still need device testing. Flattened downloads lose selectable text. Include a text explanation of the material in the message.

## Availability and lesson planning

1. Select Monday and Wednesday as possible days on a request. Check that the summary describes availability and still allows a single lesson. Change one day’s time and check the keyboard focus stays on the field.
2. Choose repeating lessons in an agreement. Check selected weekdays and generated dates with a keyboard. Exclude a date, restore it and verify the count, times and total. Compare both calendars and check how the summary wraps at 320 pixels.
3. Change the terms from another authorized session. Verify that a stale review cannot complete the agreement and that recovery guidance is available in the current language.

## Booking and calendar checks

Use the [isolated booking scenarios](privileged-identities.md#try-the-booking-scenarios) with a keyboard, a screen reader and a touch device. Repeat at 320 CSS pixels with 200% text, increased spacing and high contrast.

1. Open **My bookings**. Change the date and filter by status. Check the announced range and the local time zone. On a wide screen, activate a day in the month or week grid and check focus reaches the date heading. Narrow layouts show the same lessons in a dated list. Every action is available through the list without dragging.
2. From an accepted agreement, check the selected payment groups, lessons and amounts. Open the confirmation, press Escape and verify focus returns. Confirm once and check the reservation deadline is readable without repeated countdown announcements.
3. Propose a new time. Enter an invalid date and follow the error link. Compare the current and proposed lessons when the panels stack. If the proposed time becomes unavailable, check that the conflict is announced and the original lesson remains visible.
4. Open cancellation. Check the affected lessons, required reason and review conditions. Cancel the dialog before testing a confirmed decision. Verify the outcome is clear in words and focus reaches the result.

The [booking browser journey](../tests/Browser/bookings.mjs) checks Chromium semantics, contrast and reflow. Spoken announcements and physical touch behavior still need human verification.

## Future features and media

Follow the [six-language workflow](localization.md). Mark passages in another language with `lang`. Use the same controls and themes across roles. Check dynamic translation eligibility and define permitted assistant actions separately. Enforce authentication, authorization and consent on the server. Provide a direct keyboard path for every action.

- Offer address search with a results list for maps.
- Use a table with row and column headings for tutor comparisons.
- Use [AccessibleMedia](../resources/js/components/shared/accessible-media.tsx) for recorded video. Supply accurate caption tracks, a transcript and descriptions of essential visuals. Provide text alternatives for audio. Check caption readability, keyboard playback and accessible playback status on target devices.
- Google Meet remains the external meeting provider. Verify any claimed capabilities with the actual provider setup. BoruTutor provides no built-in conferencing or automatic recording.

## Verification

Run [the preference tests](../tests/Feature/DisplayPreferenceTest.php) separately from the [guarded browser suite](../README.md#browser-regression). The browser runner rebuilds the test database. Its `accessibility` argument selects the [guest keyboard and display checks](../tests/Browser/accessibility.mjs). Use the full run for member journeys, language changes and [layout checks](../tests/Browser/layout.mjs). Keep screenshots free of personal details, credentials and codes.

Repeat the audit in English, Amharic, Afaan Oromoo, Tigrinya, Somali and Afar at 320, 375, 390, 768, 1024, 1440 and 1536 CSS pixels. Check all three modes, high contrast, forced colours, reduced motion, 200% text, browser zoom and spacing overrides. Inspect Ethiopic and Latin glyphs for clipping. Refresh and switch accounts to check isolation.

[Automated contrast checks](../tests/Browser/contrast.mjs) sample text, input borders, labelled icon controls and focus outlines against solid colours. Inspect overlays, gradients, images and focus indicators on a device as well. Target 4.5 to 1 for normal text and 3 to 1 for large text and essential control indicators.

The [Chromium checks](../tests/Browser/semantics.mjs) inspect the browser's computed accessibility tree. They check names, roles, headings, landmarks, error descriptions and live regions. Set `EVIDENCE_DIR` to keep the generated `accessibility-*.json` counts. The files omit names, field contents, chat text and raw trees. The [assistant suite](../tests/Browser/assistant.mjs) uses simulated replies. It checks keyboard focus and status text after completion, cancellation, interruption and recovery.

Chromium page scaling tests visual zoom. The viewport matrix checks reflow separately. Neither measures physical touch behavior or actual screen reader speech. Automated checks alone cannot establish WCAG conformance.

### Test with a screen reader and keyboard

Use a fictional account and the [simulated provider](ai.md). Keep codes and recordings private. Record browser, screen reader, voice, language, zoom and operating system for each run.

1. Start an installed screen reader such as Orca. Open the welcome page and press Tab. Activate the skip link with Enter. Verify focus moves to the main content.
2. Tab to registration and press Enter. Listen for the new heading. Submit an empty form. Check the first invalid field, its name and its error. Check password manager suggestions and the password visibility control.
3. Paste a complete test code into the verification field. Check that resend availability is announced once. The countdown should stay silent. Use the security page to test a passkey and an authenticator with a backup code.
4. Open the language menu with Enter. Change the language with the arrow keys and Enter. Check the selected name and the voice used for each passage. Repeat with the theme selector.
5. Set the browser's zoom to 200%. In **Accessibility**, choose **200%** text and increase contrast. Cycle Tab and Shift+Tab. Toggle switches with Space. Press Escape and verify focus returns to the trigger. Check that each control remains visible at 320 CSS pixels.
6. Open the assistant. Check the dialog name and provider label. Send a question with Enter. Listen for progress, then the complete response. Try Shift+Enter for a new line. Cancel a display proposal, then confirm a new one. Check focus after each action.
7. Open the translation examples. Check the pending, translated and cached states. Toggle the original with the keyboard. Confirm that language and content match the current choice.
8. Mute audio and repeat the journeys using visible feedback. Test the mobile layout on a device with the keyboard open. Check touch targets, reduced motion and focus visibility. Record any missing or repeated announcements separately from visual defects.
