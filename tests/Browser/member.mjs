import { totp } from './totp.mjs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { randomBytes, randomInt } from 'node:crypto';
import { mkdirSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join } from 'node:path';
import {
    checkAccessibility,
    checkGuestDefaults,
    savePreference,
} from './accessibility.mjs';
import {
    copy,
    currentLanguage,
    selectLanguage,
    switchTimings,
} from './language.mjs';
import { widths } from './layout.mjs';
import { checkLocalization } from './localization.mjs';
import { checkTree, recordTrees } from './semantics.mjs';

const { chromium } = createRequire(import.meta.url)(
    process.env.PLAYWRIGHT_PATH || 'playwright',
);
const {
    APP_URL: base,
    SMS_CATCHER_PASSWORD: password,
    EVIDENCE_DIR: dir,
} = process.env;
assert.equal(process.env.DB_DATABASE, 'borututor_test');
assert.equal(process.env.DB_USERNAME, 'borututor_test');
assert.equal(process.env.APP_ENV, 'local');
assert.match(process.env.SMS_CATCHER_INBOX, /^phase1-[a-f0-9]{24}$/);
assert.match(process.env.SESSION_COOKIE, /^browser_[a-f0-9]{32}$/);
assert.match(base, /^http:\/\/localhost:\d+$/);
assert.ok(password && dir);
const artisan = (...args) =>
    execFileSync('php', ['artisan', ...args], {
        stdio: 'pipe',
        timeout: 45000,
    });
const freshPassword = () => randomBytes(16).toString('hex') + '!aA1';
const number = (prefix) => prefix + randomInt(10000000, 99999999);
const first = number('09'),
    second = number('07'),
    initial = randomBytes(2).toString('hex') + '!aA1',
    updated = freshPassword();
const browser = await chromium.launch();
const ctx = await browser.newContext({
    baseURL: base,
    permissions: ['clipboard-write', 'clipboard-read'],
});
const page = await ctx.newPage();
const dev = await browser.newContext({
    baseURL: base,
    httpCredentials: { username: 'developer', password },
});
const inbox = await dev.newPage();
page.setDefaultTimeout(10000);
// A full document redirect also waits for the assets served by PHP's single worker.
page.setDefaultNavigationTimeout(30000);
const errors = [],
    writes = [],
    links = new Set(),
    visited = new Set(),
    timings = [];
page.on('pageerror', (e) => errors.push(e.name));
page.on('console', (m) => {
    if (['warning', 'error'].includes(m.type())) errors.push(m.type());
});
page.on('requestfailed', (r) =>
    errors.push([
        new URL(r.url()).pathname,
        r.failure()?.errorText,
        new URL(page.url()).pathname,
    ]),
);
page.on('request', (r) => {
    if (r.method() !== 'GET') writes.push(new URL(r.url()).pathname);
});
page.on('response', (r) => {
    if (r.status() === 200 && r.request().method() === 'GET')
        visited.add(new URL(r.url()).pathname);
    if (r.status() >= 400)
        errors.push(new URL(r.url()).pathname + ' ' + r.status());
    if (r.request().method() !== 'GET')
        timings.push([
            new URL(r.url()).pathname,
            Math.round(r.request().timing().responseStart),
        ]);
});
const input = (name) => page.locator('input[name="' + name + '"]');
const fill = (name, value) => input(name).fill(value);
const button = (name) => page.getByRole('button', { name, exact: true });
const submit = (field) =>
    page
        .locator('form')
        .filter({ has: input(field) })
        .locator('[type=submit]')
        .click();
const arrived = async (path) => {
    await page.waitForURL(base + path);
    await page.locator('h1').first().waitFor();
};
const go = async (path) => {
    // Let the mounted page finish loading its fonts before replacing the document.
    await page.evaluate(async () => {
        await new Promise(requestAnimationFrame);
        await document.fonts.ready;
    });
    const r = await page.goto(path);
    assert.equal(r.status(), 200);
    await page.locator('h1').first().waitFor();
};
let checks = 0;
async function inspect(name) {
    await page.evaluate(() => document.fonts.ready);
    for (const width of widths) {
        await page.setViewportSize({
            width,
            height: width >= 1024 ? 1024 : 812,
        });
        await page.evaluate(
            () =>
                new Promise((resolve) =>
                    requestAnimationFrame(() => requestAnimationFrame(resolve)),
                ),
        );
        const state = await page.evaluate(() => ({
            overflow: document.documentElement.scrollWidth > window.innerWidth,
            unlabelled: [
                ...document.querySelectorAll(
                    'input:enabled:not([type=hidden])',
                ),
            ].filter(
                (el) =>
                    el.offsetWidth > 0 &&
                    el.getAttribute('aria-hidden') !== 'true' &&
                    !el.labels?.length &&
                    !el.getAttribute('aria-label') &&
                    !el.getAttribute('aria-labelledby'),
            ).length,
            links: [...document.links].map((a) => a.pathname),
        }));
        if (state.overflow || state.unlabelled) console.error(width, state);
        assert.ok(
            !state.overflow && !state.unlabelled,
            name + ' layout or field label at ' + width,
        );
        state.links.forEach((l) => links.add(l));
        if ([375, 1536].includes(width)) {
            const secrets = page.locator(
                'input[type=password],input[name=password],input[name=code],input[name=recovery_code],#setup-key',
            );
            assert.ok(
                await secrets.evaluateAll((fields) =>
                    fields.every((field) => !field.value),
                ),
            );
            await page.screenshot({
                path: join(dir, name + '-' + width + '.png'),
                fullPage: true,
                animations: 'disabled',
                mask: [secrets],
            });
        }
        checks++;
    }
    console.log('Checked', name);
}
async function messages() {
    const r = await dev.request.get('/sms-catcher/api/messages');
    assert.equal(r.status(), 200);
    return (await r.json()).messages;
}
async function verify(mobile, purpose, expected) {
    await arrived('/verify-mobile');
    await input('code').waitFor();
    if (purpose === 'registration') {
        await inspect('verify');
        assert.ok(
            !(await messages()).some((m) => m.to === '+251' + mobile.slice(1)),
        );
        artisan('sms:recover');
    }
    const otp = await deliverCode(mobile, purpose, 'en');
    await input('code').focus();
    await page.evaluate((text) => navigator.clipboard.writeText(text), otp);
    await page.keyboard.press('Control+v');
    await page.evaluate(() => navigator.clipboard.writeText(''));
    assert.ok((await input('code').inputValue()) === otp);
    await submit('code');
    await arrived(expected);
    console.log('Delivered once, verified', purpose);
}
async function deliverCode(mobile, purpose, locale) {
    artisan(
        'queue:work',
        'database',
        '--stop-when-empty',
        '--sleep=0',
        '--tries=3',
    );
    const sent = (await messages()).filter(
        (m) => m.to === '+251' + mobile.slice(1),
    );
    assert.equal(sent.length, purpose === 'recovery' ? 2 : 1);
    const matches = sent.filter(
        (m) => m.body.replace(/\d{6}/, ':code') === copy[locale].sms[purpose],
    );
    assert.equal(matches.length, 1);
    const otp = matches[0].body.match(/\d{6}/)?.[0];
    assert.ok(otp);
    const r = await inbox.goto('/sms-catcher');
    assert.equal(r.status(), 200);
    // The inbox list truncates long messages. Open the exact delivery.
    await inbox.locator('a.message[href$="' + matches[0].id + '"]').click();
    const body = await inbox.locator('.bubble').innerText();
    assert.ok(body.includes(otp) && body === matches[0].body);
    return otp;
}
async function logout() {
    await button('Menu').click();
    await page.locator('[data-test=logout-button]').click();
    await arrived('/');
}
async function login(mobile, pw, expected) {
    await go('/login');
    await fill('mobile', mobile);
    await fill('password', pw);
    await submit('mobile');
    await arrived(expected);
}
async function security(pw) {
    await go('/settings/security');
    if (page.url().endsWith('/confirm-password')) {
        await inspect('confirm');
        await fill('password', pw);
        await submit('password');
    }
    await arrived('/settings/security');
}
async function cancelGoogleSignIn(context, locale) {
    // Inertia uses HTTP 409 for external navigation. Keep that response separate
    // from the unexpected errors collected on the main page.
    const oauth = await context.newPage();
    oauth.setDefaultTimeout(10000);
    oauth.setDefaultNavigationTimeout(30000);
    await oauth.route('https://accounts.google.com/**', async (route) => {
        const url = new URL(route.request().url());
        assert.equal(url.pathname, '/o/oauth2/v2/auth');
        const callback = new URL(url.searchParams.get('redirect_uri'));
        assert.equal(callback.href, base + '/auth/google/callback');
        assert.ok(url.searchParams.has('state'));
        assert.equal(url.searchParams.get('code_challenge_method'), 'S256');
        callback.searchParams.set('state', url.searchParams.get('state'));
        callback.searchParams.set('error', 'access_denied');
        await route.fulfill({
            status: 302,
            headers: { location: callback.href },
        });
    });
    await oauth.goto('/login');
    await currentLanguage(oauth, locale);
    const click = (name) =>
        oauth.getByRole('button', { name, exact: true }).click();
    await click(copy[locale].access.googleContinue);
    const alert = oauth.getByRole('alert');
    await alert
        .filter({ hasText: copy[locale].google.cancelled })
        .first()
        .waitFor();
    assert.equal(oauth.url(), base + '/login');
    await currentLanguage(oauth, locale);
    if (locale === 'en') {
        await selectLanguage(oauth, 'am');
        await alert
            .filter({ hasText: copy.am.google.cancelled })
            .first()
            .waitFor();
        await selectLanguage(oauth, 'en');
        await alert
            .filter({ hasText: copy.en.google.cancelled })
            .first()
            .waitFor();
    }
    await oauth.close();
    console.log('Google redirect, cancellation and translation passed');
}
async function runSuite() {
    mkdirSync(dir, { recursive: true });
    const cdp = await ctx.newCDPSession(page);
    await go('/');
    assert.ok(
        (await ctx.cookies()).some(
            (cookie) => cookie.name === process.env.SESSION_COOKIE,
        ),
        'Unexpected local server',
    );
    assert.equal((await ctx.request.get('/sms-catcher')).status(), 401);
    assert.equal((await messages()).length, 0);
    if (process.argv[2] === 'ai' || process.argv[2] === 'translation') {
        assert.equal(process.env.AI_FAKE, 'true');
        assert.equal(process.env.OPENAI_API_KEY, '');
        if (process.argv[2] === 'ai') {
            const { checkAssistant } = await import('./assistant.mjs');
            await checkAssistant({
                browser,
                base,
                dir,
                deliverCode,
                freshPassword,
                number,
            });
        }
        const { checkTranslations } = await import('./translation.mjs');
        await checkTranslations({ page, artisan, dir });
        return;
    }
    assert.equal(await page.getByTestId('assistant-open').count(), 0);
    if (process.argv[2] === 'localization') return localizedJourneys();
    if (process.argv[2] !== 'member')
        await checkAccessibility({ browser, base, dir });
    if (process.argv[2] === 'accessibility') return;
    await inspect('welcome');
    for (const path of [
        '/how-it-works',
        '/about',
        '/faq',
        '/contact',
        '/find-work',
        '/courses-books',
        '/volunteer',
    ])
        await go(path);
    await go('/');
    await cancelGoogleSignIn(ctx, 'en');
    await go('/dashboard');
    await arrived('/login');
    await inspect('login');
    await page.keyboard.press('Tab');
    assert.ok(
        await page.evaluate(() => document.activeElement !== document.body),
    );
    await page.setViewportSize({ width: 375, height: 812 });
    await button('Menu').focus();
    await page.keyboard.press('Enter');
    const drawer = page.getByRole('dialog');
    await drawer.waitFor();
    for (const locale of ['om', 'en']) {
        await drawer.getByTestId('language-switcher').click();
        await page.locator('[data-locale="' + locale + '"]').click();
        await page
            .getByRole('menuitemradio')
            .first()
            .waitFor({ state: 'detached' });
        await currentLanguage(page, locale);
        await drawer
            .getByRole('heading', { name: copy[locale].common.menu })
            .waitFor();
    }
    await page.keyboard.press('Escape');
    await page.getByRole('dialog').waitFor({ state: 'hidden' });
    await page.waitForFunction(
        () => document.activeElement?.getAttribute('aria-label') === 'Menu',
    );
    await selectLanguage(page, 'am');
    await selectLanguage(page, 'en');
    await ctx.setOffline(true);
    const offline = page.getByText(
        'Connection lost. Check your network and try again.',
        { exact: true },
    );
    await offline.first().waitFor();
    await selectLanguage(page, 'am', { offline: true });
    await page
        .getByText(/ግንኙነት ተቋርጧል/)
        .first()
        .waitFor();
    await selectLanguage(page, 'en', { offline: true });
    await ctx.setOffline(false);
    await offline.first().waitFor({ state: 'hidden' });
    await page.locator('a[href$="/forgot-password"]').first().click();
    await arrived('/forgot-password');
    await page.goBack();
    await arrived('/login');
    await go('/enrol-mobile');
    await inspect('legacy');
    await go('/register');
    await inspect('register');
    artisan(
        'queue:work',
        'database',
        '--stop-when-empty',
        '--sleep=0',
        '--tries=3',
    );
    await fill('name', 'ሰላም አበበ');
    await selectLanguage(page, 'am');
    assert.ok((await input('name').inputValue()) === 'ሰላም አበበ');
    await submit('name');
    await page.getByRole('alert').first().waitFor();
    const alerts = page.getByRole('alert');
    const amharicErrors = await alerts.allTextContents();
    assert.ok(
        amharicErrors.length >= 2 &&
            amharicErrors.every((message) =>
                /\p{Script=Ethiopic}/u.test(message),
            ),
    );
    await inspect('register-am');
    const beforeToggles = writes.length;
    await selectLanguage(page, 'en');
    const englishErrors = await alerts.allTextContents();
    assert.ok(
        englishErrors.length === amharicErrors.length &&
            englishErrors.every(
                (message) => !/\p{Script=Ethiopic}/u.test(message),
            ),
    );
    await selectLanguage(page, 'am');
    assert.ok(
        (await alerts.allTextContents()).every(
            (text, index) => text === amharicErrors[index],
        ),
    );
    await fill('mobile', first);
    const strength = page.locator('#password-hint [role=status]').first();
    await fill('password', initial.slice(0, 7));
    assert.ok((await strength.innerText()).includes('ደካማ'));
    await fill('password', initial);
    assert.ok((await strength.innerText()).includes('ጥሩ'));
    await selectLanguage(page, 'en');
    assert.ok((await strength.innerText()).includes('Good'));
    await fill('password', freshPassword());
    assert.ok((await strength.innerText()).includes('Very strong'));
    await fill('password', initial);
    await fill('password_confirmation', initial.slice(0, 7));
    const confirmation = page.locator('#password_confirmation-hint');
    assert.ok((await confirmation.innerText()).includes('don’t match'));
    await fill('password_confirmation', initial);
    assert.ok((await confirmation.innerText()).includes('Passwords match.'));
    assert.deepEqual(writes.slice(beforeToggles), [
        '/language',
        '/language',
        '/language',
    ]);
    console.log(
        'Live validation, locale switches and eight-character password passed',
    );
    await button('Show password').first().click();
    assert.equal(await input('password').getAttribute('type'), 'text');
    const count = writes.length;
    await submit('name');
    await verify(first, 'registration', '/dashboard');
    assert.equal(
        writes.slice(count).filter((path) => path === '/register').length,
        1,
    );
    await inspect('account');
    await go('/profile');
    await go('/profile/tutor');
    await go('/saved-tutors');
    await go('/requests');
    await go('/bookings');
    await page.locator('#booking-range').waitFor();
    await go('/agreements');
    await page.getByText(copy.en.requests.rqEmpty, { exact: true }).waitFor();
    await go('/requests/create');
    await go('/saved-work');
    await go('/tutors');
    await go('/family');
    await go('/groups');
    await go('/observation');
    await go('/messages');
    await page
        .getByText(copy.en.communication.msgNone, { exact: true })
        .waitFor();
    await checkTree(page, 'en', 'empty-messages');
    await go('/settings/support');
    await checkTree(page, 'en', 'support-settings');
    const captions = page.locator('input[value=supportCaptions]');
    await captions.press('Space');
    await page.locator('a[href="#main"]').press('Enter');
    await page.locator('main:focus').waitFor();
    assert.ok(
        await captions.isChecked(),
        'Skip link must preserve unsaved choices',
    );
    await go('/notifications');
    await page
        .getByText(copy.en.notifications.inboxEmpty, { exact: true })
        .waitFor();
    await checkTree(page, 'en', 'empty-inbox');
    await go('/settings/profile');
    await inspect('profile');
    await selectLanguage(page, 'am');
    await inspect('profile-am');
    await selectLanguage(page, 'en');
    await fill('name', 'Demo Member');
    await page.locator('[data-test=update-profile-button]').click();
    await page.getByText('Profile updated.', { exact: true }).first().waitFor();
    await go('/settings/appearance');
    await savePreference(page, () => button('Dark').click(), {
        appearance: 'dark',
    });
    await page.locator('html.dark').waitFor();
    await inspect('dark');
    await savePreference(page, () => button('Light').click(), {
        appearance: 'light',
    });
    await logout();
    await checkGuestDefaults(page);
    await login(first, initial, '/dashboard');
    await logout();
    await go('/forgot-password');
    await inspect('forgot');
    await fill('mobile', first);
    await submit('mobile');
    await verify(first, 'recovery', '/reset-password');
    await inspect('reset');
    await fill('password', updated);
    await fill('password_confirmation', updated);
    await submit('password');
    await arrived('/login');
    await login(first, updated, '/dashboard');
    await go('/settings/profile');
    await fill('mobile', second);
    await fill('current_password', updated);
    await submit('mobile');
    await verify(second, 'change', '/settings/profile');
    await security(updated);
    await inspect('security');
    // Attach the virtual device to the current security page after full navigations.
    await page.bringToFront();
    await cdp.send('WebAuthn.enable');
    await cdp.send('WebAuthn.addVirtualAuthenticator', {
        options: {
            protocol: 'ctap2',
            transport: 'internal',
            hasResidentKey: true,
            hasUserVerification: true,
            isUserVerified: true,
            automaticPresenceSimulation: true,
        },
    });
    await button('Add passkey').click();
    await page.locator('#passkey-name:focus').waitFor();
    await checkTree(page, 'en', 'passkey-registration', cdp);
    await page.locator('#passkey-name').fill('Virtual device');
    await button('Register passkey').click();
    await button('Remove passkey Virtual device').waitFor();
    await logout();
    await go('/login');
    await button('Log in with a passkey').click();
    await arrived('/dashboard');
    await security(updated);
    await button('Remove passkey Virtual device').click();
    await button('Remove passkey').click();
    await button('Remove passkey Virtual device').waitFor({
        state: 'detached',
    });
    console.log('Virtual WebAuthn registration, login and removal passed');
    await button('Enable 2FA').click();
    const secret = await page.locator('#setup-key').inputValue();
    const setupStep = Math.floor(Date.now() / 30000);
    await page.locator('[role=dialog] #code').fill(totp(secret));
    await button('Confirm').click();
    await button('View backup codes').click();
    const backup = page.locator('ul.font-mono li').first();
    const prior = await backup.innerText();
    await button('Regenerate codes').click();
    await page.locator('[data-test=confirm-action]').click();
    await page.waitForFunction((previous) => {
        const next = document.querySelector('ul.font-mono li')?.innerText;
        return next && next !== previous;
    }, prior);
    const current = await backup.innerText();
    await button('Hide backup codes').click();
    await logout();
    await login(second, updated, '/two-factor-challenge');
    await inspect('two-factor');
    await checkTree(page, 'en', 'two-factor', cdp);
    // Fortify rejects a second use of the setup time step.
    const wait = (setupStep + 1) * 30000 + 250 - Date.now();
    if (wait > 0) await new Promise((resolve) => setTimeout(resolve, wait));
    await fill('code', totp(secret));
    await submit('code');
    await arrived('/dashboard');
    await logout();
    await login(second, updated, '/two-factor-challenge');
    await button('Use a backup code').click();
    await fill('recovery_code', current);
    await submit('recovery_code');
    await arrived('/dashboard');
    await security(updated);
    await button('Disable 2FA').click();
    await page
        .getByRole('dialog')
        .getByText('Disable 2FA', { exact: true })
        .last()
        .click();
    await button('Enable 2FA').waitFor();
    console.log(
        'TOTP, recovery code regeneration, backup login, removal passed',
    );
    const finalPassword = freshPassword();
    await fill('current_password', updated);
    await fill('password', finalPassword);
    await fill('password_confirmation', finalPassword);
    await page.locator('[data-test=update-password-button]').click();
    await page
        .getByText('Password updated. Other sessions have ended.', {
            exact: true,
        })
        .first()
        .waitFor();
    assert.equal(await input('password').inputValue(), '');
    assert.equal(await page.locator('#password_confirmation-hint').count(), 0);
    assert.equal(
        (
            await page
                .locator('#password-hint [role=status]')
                .first()
                .innerText()
        ).trim(),
        'Password strength',
    );
    await button('Log out other sessions').click();
    await page.locator('[data-test=confirm-action]').click();
    await page
        .getByText('Other sessions have ended.', { exact: true })
        .first()
        .waitFor();
    await go('/settings/profile');
    await page.locator('[data-test=delete-user-button]').click();
    await page.getByRole('dialog').waitFor();
    await checkTree(page, 'en', 'account-deletion', cdp);
    await page.keyboard.press('Escape');
    await page.getByRole('dialog').waitFor({ state: 'hidden' });
    await page.locator('[data-test=delete-user-button]').click();
    await fill('password', finalPassword);
    await page.locator('[data-test=confirm-delete-user-button]').click();
    await arrived('/');
    console.log({ checks, links: [...links], errors, timings });
    assert.deepEqual(
        [...links].filter((path) => !visited.has(path)),
        [],
    );
    assert.deepEqual(errors, []);
    if (process.argv[2] !== 'member') await localizedJourneys();
}

async function localizedJourneys() {
    await checkLocalization({
        browser,
        base,
        dir,
        artisan,
        deliverCode,
        cancelGoogleSignIn,
        freshPassword,
        number,
    });
    console.log('Language POST to visible update', switchTimings());
}

try {
    await runSuite();
    recordTrees(dir, process.argv[2]);
} catch (e) {
    console.error(
        'Browser failure',
        e.name,
        e.stack
            .split('\n')
            .filter((line) => line.includes('tests/Browser/'))
            .slice(0, 4),
        new URL(page.url()).pathname,
        errors,
        timings,
    );
    console.error('UI alerts', await page.locator('[role=alert]').count());
    process.exitCode = 1;
} finally {
    await browser.close();
}
