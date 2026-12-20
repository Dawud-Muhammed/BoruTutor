# Accessibility and display

BoruTutor targets [WCAG 2.2 levels A and AA](https://www.w3.org/TR/WCAG22/). Guests and members can open **Accessibility** beside the language and theme controls in the header or mobile menu. Members can also open **Settings → Appearance**. These controls work independently of AI, payment, microphone access and disability disclosure.

## Screen audit

These checks come from source review. Use fictional accounts. Record browser and assistive technology results separately.

| Screen or component                                | Reproduction steps                                                              | Impact                                                    | Correction to check                                                                                      |
| -------------------------------------------------- | ------------------------------------------------------------------------------- | --------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| Welcome and public header                          | Press Tab, then Enter. Open registration and go Back.                           | Repeated navigation hides page changes.                   | Put the skip link first. Focus the new heading or main content. Hide decorative art from screen readers. |
| Mobile menu and account dropdown                   | Enlarge text, open each menu and press Escape.                                  | Clipped choices or lost focus block navigation.           | Allow scrolling, include the visible name in the trigger label and restore focus.                        |
| Language and theme menus                           | Press Enter, move with arrows, select and reopen.                               | Icons alone hide the current choice.                      | Mark checked items and label each language in its own language.                                          |
| Login and existing member enrollment               | Autofill credentials, switch second factor and submit invalid input.            | Missed errors prevent sign-in.                            | Label the optional factor. Focus the first invalid field in the submitted form.                          |
| Registration                                       | Enter mismatched passwords.                                                     | Colour alone obscures requirements.                       | Show strength, requirements and match in words.                                                          |
| Google sign-in                                     | Cancel pending registration in Dark mode.                                       | Primary blue on muted dark gives only 2.94 to 1 contrast. | Use the shared link colour for cancellation.                                                             |
| Mobile verification and SMS recovery               | Paste a spaced code. Request another after the wait.                            | A spoken countdown interrupts entry.                      | Use one labelled input with autofill. Announce resend availability once and refocus the code field.      |
| Password recovery, reset and identity confirmation | Try a wrong number or rejected password.                                        | Members can get stuck.                                    | Offer restart or cancellation and password manager support. Preserve expiry and attempt limits.          |
| Dashboard and settings                             | Open a card, switch sections and go Back.                                       | Repeated headings obscure the destination.                | Give pages distinct titles, name navigation landmarks and mark the current section.                      |
| Profile and mobile replacement                     | Submit an empty name, then an invalid new number.                               | Errors can point to another form.                         | Associate each hint and error with its input. Distinguish verified and proposed numbers.                 |
| Security and account deletion                      | Open and cancel the session revocation, Google disconnect and deletion dialogs. | Accidental submission can remove access.                  | Explain consequences, require confirmation and retain password checks.                                   |
| Two-factor setup and login                         | Enroll without scanning the image. Try a backup code.                           | Camera dependence blocks setup.                           | Offer a labelled setup key, copy button and backup entry option.                                         |
| Backup codes and passkeys                          | Reveal and replace codes. Add, cancel and remove a named key.                   | Unclear changes risk lockout.                             | Expose expanded state, warn before replacement, identify the key and focus a surviving control.          |
| Appearance and dialogs                             | Set 200% text, cycle Tab and Shift+Tab, reset and press Escape.                 | Controls can move offscreen.                              | Contain focus, allow vertical scrolling and keep reset reachable.                                        |
| Loading, notifications and offline states          | Submit twice, disconnect and retry after reconnecting.                          | A spinner or sound alone leaves the outcome unclear.      | Disable repeat submissions, expose busy state and give one localized message per outcome.                |
| Error pages                                        | Request a missing route directly.                                               | Failed scripts can hide recovery steps.                   | Render the status, heading, guidance and Home link in Blade.                                             |

## Shared behavior

[AppLayout](../resources/js/layouts/app-layout.tsx) owns the main landmark. [Navigation focus](../resources/js/hooks/use-navigation-focus.ts) follows path changes. Keep focus in place for filters and other updates on the same path. Use links for destinations and buttons for actions. Support Enter on links and Enter or Space on buttons. Keep focus visible above panels and the on-screen keyboard. Aim for 44 by 44 CSS pixel targets. Provide a single-pointer alternative to gestures.

Reuse [FormField](../resources/js/components/shared/form-field.tsx) for labels, descriptions and errors. Keep safe input after failures. Use polite status text for progress and alerts for errors. Announce meaningful changes once. Keep individual keystrokes, countdown ticks and streamed tokens out of live regions.

### Appearance and privacy

[The initial page head](../resources/views/display-head.blade.php) applies the palette and text size before the app loads. [AppearanceProvider](../resources/js/hooks/use-appearance.tsx) previews changes immediately. System follows the device's colour scheme. Light and Dark keep the selected palette. Choose text sizes from 100% to 200% in 25 percentage point steps. Five switches increase contrast, reduce motion, add spacing, underline links and simplify decoration. **Restore defaults** selects System, sets text to 100% and clears the switches.

[DisplayPreferences](../app/Data/DisplayPreferences.php) defines valid values. Guest changes stay encrypted in the session. A legacy appearance cookie supplies a guest fallback. Members use encrypted account storage. `PATCH /preferences` checks the active account against the tab's scope. [The update action](../app/Actions/Preferences/UpdateDisplayPreferences.php) merges changes under a lock for members. Failed saves restore the previous choice. Signing in loads the member's own settings.

Keep preferences out of public profiles, search, analytics and AI requests. Sharing accommodations would need separate authorization and explicit consent.

### Design tokens

[The stylesheet](../resources/css/app.css) maps white `#FFFFFF`, electric blue `#1455FF` and terracotta `#B83E1B` to semantic colours. Use `bg-card` with `text-foreground`, `bg-primary` with `text-primary-foreground`, and `text-link` for links. Reuse input, focus ring, overlay, warning, success, assistant and translation tokens. Preserve forced colours, increased contrast and reduced motion. Pair colour with a label, icon or border.

## Future features and media

Follow the [six-language workflow](localization.md). Mark passages in another language with `lang`. Use the same controls and themes across roles. Check dynamic translation eligibility and define permitted assistant actions separately. Enforce authentication, authorization and consent on the server. Provide a direct keyboard path for every action.

- Offer labelled position and zoom controls for cropping, and address search with a results list for maps.
- Pair calendars with typed dates. Use labelled choices for booking slots and a table with row and column headings for tutor comparisons.
- Use [AccessibleMedia](../resources/js/components/shared/accessible-media.tsx) for recorded video. Supply accurate caption tracks, a transcript and descriptions of essential visuals. Provide text alternatives for audio. Check caption readability, keyboard playback and accessible playback status on target devices.
- Google Meet remains the external meeting provider. Verify any claimed capabilities with the actual provider setup. BoruTutor provides no built-in conferencing or automatic recording.

## Verification

Run [the preference tests](../tests/Feature/DisplayPreferenceTest.php) separately from the [guarded browser suite](../README.md#browser-regression). The browser runner rebuilds the test database. Its `accessibility` argument selects the [guest keyboard and display checks](../tests/Browser/accessibility.mjs). Use the full run for member journeys, language changes and [layout checks](../tests/Browser/layout.mjs). Keep screenshots free of personal details, credentials and codes.

Repeat the audit in English, Amharic, Afaan Oromoo, Tigrinya, Somali and Afar at 320, 375, 390, 768, 1024, 1440 and 1536 CSS pixels. Check all three modes, high contrast, forced colours, reduced motion, 200% text, browser zoom and spacing overrides. Inspect Ethiopic and Latin glyphs for clipping. Refresh and switch accounts to check isolation.

[Automated contrast checks](../tests/Browser/contrast.mjs) sample solid text and input borders. Check overlays, images and focus indicators separately. Target 4.5 to 1 for normal text and 3 to 1 for large text and essential control indicators. Record actual screen reader announcements, touch behavior, physical keyboard focus and device media controls separately. Automated checks alone cannot establish WCAG conformance.
