import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createHmac, randomBytes, randomInt } from 'node:crypto';
import { mkdirSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join } from 'node:path';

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
const errors = [],
    writes = [],
    links = new Set(),
    visited = new Set(),
    timings = [];
page.on('pageerror', (e) => errors.push(e.name));
page.on('console', (m) => {
    if (['warning', 'error'].includes(m.type())) errors.push(m.type());
});
page.on('requestfailed', (r) => errors.push(new URL(r.url()).pathname));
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
    const r = await page.goto(path);
    assert.equal(r.status(), 200);
    await page.locator('h1').first().waitFor();
};
const widths = [320, 375, 390, 768, 1024, 1440, 1536];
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
    if (purpose === 'sign-up') {
        await inspect('verify');
        assert.ok(
            !(await messages()).some((m) => m.to === '+251' + mobile.slice(1)),
        );
        artisan('sms:recover');
    }
    artisan(
        'queue:work',
        'database',
        '--stop-when-empty',
        '--sleep=0',
        '--tries=3',
    );
    const matches = (await messages()).filter(
        (m) => m.to === '+251' + mobile.slice(1) && m.body.includes(purpose),
    );
    assert.equal(matches.length, 1);
    const otp = matches[0].body.match(/\b\d{6}\b/)?.[0];
    assert.ok(otp);
    const r = await inbox.goto('/sms-catcher');
    assert.equal(r.status(), 200);
    assert.ok((await inbox.locator('body').innerText()).includes(otp));
    await input('code').focus();
    await page.evaluate((text) => navigator.clipboard.writeText(text), otp);
    await page.keyboard.press('Control+v');
    await page.evaluate(() => navigator.clipboard.writeText(''));
    assert.ok((await input('code').inputValue()) === otp);
    await submit('code');
    await arrived(expected);
    console.log('Delivered once, verified', purpose);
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
async function cancelGoogleSignIn() {
    // Inertia uses HTTP 409 for external navigation. Keep that response separate
    // from the unexpected errors collected on the main page.
    const oauth = await ctx.newPage();
    oauth.setDefaultTimeout(10000);
    await oauth.route('https://accounts.google.com/**', async (route) => {
        const url = new URL(route.request().url());
        assert.equal(url.pathname, '/o/oauth2/v2/auth');
        const callback = new URL(url.searchParams.get('redirect_uri'));
        assert.equal(callback.href, base + '/auth/google/callback');
        assert.ok(url.searchParams.has('state'));
        callback.searchParams.set('state', url.searchParams.get('state'));
        callback.searchParams.set('error', 'access_denied');
        await route.fulfill({
            status: 302,
            headers: { location: callback.href },
        });
    });
    await oauth.goto('/login');
    const click = (name) =>
        oauth.getByRole('button', { name, exact: true }).click();
    await click('Continue with Google');
    const alert = oauth.getByRole('alert');
    await alert
        .filter({ hasText: 'Google sign-in was cancelled.' })
        .first()
        .waitFor();
    assert.equal(oauth.url(), base + '/login');
    await click('አማርኛ');
    await alert
        .filter({ hasText: 'በGoogle የመግባት ሂደቱ ተሰርዟል' })
        .first()
        .waitFor();
    await click('English');
    await oauth.close();
    console.log('Google redirect, cancellation and translation passed');
}
function totp(secret) {
    const bits = [...secret]
        .map((ch) =>
            'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
                .indexOf(ch)
                .toString(2)
                .padStart(5, '0'),
        )
        .join('');
    const key = Buffer.from(
        bits.match(/.{8}/g).map((byte) => parseInt(byte, 2)),
    );
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
    const digest = createHmac('sha1', key).update(counter).digest();
    return String(
        (digest.readUInt32BE(digest[19] & 15) & 0x7fffffff) % 1e6,
    ).padStart(6, '0');
}

try {
    mkdirSync(dir, { recursive: true });
    const cdp = await ctx.newCDPSession(page);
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
    await go('/');
    assert.ok(
        (await ctx.cookies()).some(
            (cookie) => cookie.name === process.env.SESSION_COOKIE,
        ),
        'Unexpected local server',
    );
    assert.equal((await ctx.request.get('/sms-catcher')).status(), 401);
    assert.equal((await messages()).length, 0);
    await inspect('welcome');
    await cancelGoogleSignIn();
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
    await page.getByRole('dialog').waitFor();
    await page.keyboard.press('Escape');
    await page.getByRole('dialog').waitFor({ state: 'hidden' });
    await page.waitForFunction(
        () => document.activeElement?.getAttribute('aria-label') === 'Menu',
    );
    await ctx.setOffline(true);
    const offline = page.getByText(
        'Connection lost. Check your network and try again.',
        { exact: true },
    );
    await offline.first().waitFor();
    await button('አማርኛ').click();
    await page
        .getByText(/ግንኙነት ተቋርጧል/)
        .first()
        .waitFor();
    await button('English').click();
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
    await button('አማርኛ').click();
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
    await button('English').click();
    const englishErrors = await alerts.allTextContents();
    assert.ok(
        englishErrors.length === amharicErrors.length &&
            englishErrors.every(
                (message) => !/\p{Script=Ethiopic}/u.test(message),
            ),
    );
    await button('አማርኛ').click();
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
    await button('English').click();
    assert.ok((await strength.innerText()).includes('Good'));
    await fill('password', freshPassword());
    assert.ok((await strength.innerText()).includes('Very strong'));
    await fill('password', initial);
    await fill('password_confirmation', initial.slice(0, 7));
    const confirmation = page.locator('#password_confirmation-hint');
    assert.ok((await confirmation.innerText()).includes('don’t match'));
    await fill('password_confirmation', initial);
    assert.ok((await confirmation.innerText()).includes('Passwords match.'));
    assert.equal(writes.length, beforeToggles);
    console.log(
        'Live validation, locale switches and eight-character password passed',
    );
    await button('Show password').first().click();
    assert.equal(await input('password').getAttribute('type'), 'text');
    const count = writes.length;
    await submit('name');
    await verify(first, 'sign-up', '/dashboard');
    assert.equal(
        writes.slice(count).filter((path) => path === '/register').length,
        1,
    );
    await inspect('account');
    await go('/settings/profile');
    await inspect('profile');
    await button('አማርኛ').click();
    await inspect('profile-am');
    await button('English').click();
    await fill('name', 'Demo Member');
    await page.locator('[data-test=update-profile-button]').click();
    await page.getByText('Profile updated.', { exact: true }).first().waitFor();
    await go('/settings/appearance');
    await button('Dark').click();
    await page.locator('html.dark').waitFor();
    await inspect('dark');
    await button('Light').click();
    await logout();
    await login(first, initial, '/dashboard');
    await logout();
    await go('/forgot-password');
    await inspect('forgot');
    await fill('mobile', first);
    await submit('mobile');
    await verify(first, 'password reset', '/reset-password');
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
    await verify(second, 'mobile change', '/settings/profile');
    await security(updated);
    await inspect('security');
    await button('Add passkey').click();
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
    await page.waitForFunction((previous) => {
        const next = document.querySelector('ul.font-mono li')?.innerText;
        return next && next !== previous;
    }, prior);
    const current = await backup.innerText();
    await button('Hide backup codes').click();
    await logout();
    await login(second, updated, '/two-factor-challenge');
    await inspect('two-factor');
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
    await page
        .getByText('Other sessions have ended.', { exact: true })
        .first()
        .waitFor();
    await go('/settings/profile');
    await page.locator('[data-test=delete-user-button]').click();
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
} catch (e) {
    console.error(
        'Browser failure',
        e.name,
        e.stack
            .split('\n')
            .filter((line) => line.includes('member.mjs:'))
            .slice(-2),
        new URL(page.url()).pathname,
        errors,
        timings,
    );
    console.error('UI alerts', await page.locator('[role=alert]').count());
    process.exitCode = 1;
} finally {
    await browser.close();
}
