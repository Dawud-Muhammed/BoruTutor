import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { join } from 'node:path';
import { writeFileSync } from 'node:fs';
import { totp } from './totp.mjs';
import { randomInt, randomBytes } from 'node:crypto';
import { checkTree, recordTrees } from './semantics.mjs';
import { checkContrast } from './contrast.mjs';
import { checkReflow, widths } from './layout.mjs';
import { selectLanguage, copy, languages, switchTimings } from './language.mjs';
import { savePreference } from './accessibility.mjs';

const { APP_URL: base, EVIDENCE_DIR: dir } = process.env;
assert.equal(base, 'http://localhost:8015');
assert.equal(process.env.BORUTUTOR_BROWSER, 'phase2');
assert.equal(process.env.DB_DATABASE, 'borututor_test');
assert.equal(process.env.AI_FAKE, 'true');
assert.ok(dir && !process.env.OPENAI_API_KEY);
const { chromium } = createRequire(import.meta.url)(
    process.env.PLAYWRIGHT_PATH || 'playwright',
);
const demo = (action) =>
    execFileSync('bash', ['scripts/access-demo.sh', action], {
        stdio: 'pipe',
        encoding: 'utf8',
    });
const fixture = () => JSON.parse(demo('fixture'));
const browser = await chromium.launch();
const errors = [];
const stats = {
    layouts: 0,
    contrast: 0,
    screens: [],
    denials: [],
    responses: [],
};
const test = (p, id) => p.locator('[data-test="' + id + '"]').first();
const field = (p, name) => p.locator('[name="' + name + '"]:visible').first();
const link = (p, path) => p.locator('a[href="' + path + '"]:visible').first();
const pathOf = (p) => new URL(p.url()).pathname;
const status = async (p, path, expected = 200) => {
    const response = await p.goto(path);
    assert.equal(response.status(), expected, path);
    assert.ok(response.headers()['cache-control'].includes('no-store'));
    if (expected !== 200) stats.denials.push(expected);
    await p.locator('h1').first().waitFor();
};
const absent = async (p, selector) =>
    assert.equal(await p.locator(selector).count(), 0, selector);
async function screen(p, name) {
    await p.evaluate(() => document.fonts.ready);
    await p.screenshot({
        path: join(dir, name + '.png'),
        fullPage: true,
        animations: 'disabled',
        mask: [
            p.locator(
                'input[name=mobile],input[name=password],input[name=code]',
            ),
            p.getByText(/251.*[•]/),
        ],
    });
    stats.screens.push(name);
}
async function inspect(p, name, locale = 'en', sizes = [1440, 320]) {
    await p.locator('h1').first().waitFor();
    await checkTree(p, locale, name);
    stats.contrast += await checkContrast(p, name);
    for (const width of sizes) {
        await p.setViewportSize({ width, height: 920 });
        await checkReflow(p, locale, name + ' ' + width);
        stats.layouts++;
    }
    await p.setViewportSize({ width: 1440, height: 920 });
}
async function login(key) {
    const context = await browser.newContext({
        baseURL: base,
        viewport: { width: 1440, height: 920 },
        colorScheme: 'light',
    });
    await context.route('**/*', (route) =>
        new URL(route.request().url()).origin === base
            ? route.continue()
            : route.abort(),
    );
    context.on('weberror', () => errors.push('page error'));
    const p = await context.newPage();
    p.setDefaultTimeout(9000);
    const account = fixture()[key];
    await status(p, '/login');
    await field(p, 'mobile').fill(account.mobile);
    await field(p, 'password').fill(account.password);
    await test(p, 'login-button').click();
    if (key !== 'member') {
        await p.waitForURL(base + '/two-factor-challenge');
        await field(p, 'code').fill(String(fixture()[key].code));
        await p
            .locator('form')
            .filter({ has: field(p, 'code') })
            .locator('[type=submit]')
            .click();
    }
    await p.waitForURL(base + '/dashboard');
    await inspect(p, key, 'en', widths);
    await screen(p, key);
    console.log('Authenticated and rendered', key);
    return p;
}
async function confirm(p, id, reason = 'team') {
    const trigger =
        id === 'reassign'
            ? p.locator('[data-test=reassign]:enabled:visible').first()
            : test(p, id);
    await trigger.focus();
    await p.keyboard.press('Enter');
    const dialog = p.getByRole('dialog');
    await dialog.waitFor();
    await dialog.locator('select[name=reason]').selectOption(reason);
    await checkTree(p, 'en', 'confirmation-' + id);
    if (!stats.responses.length) {
        await checkReflow(p, 'en', 'confirmation');
        stats.layouts++;
        await screen(p, 'confirmation');
    }
    const [response] = await Promise.all([
        p.waitForResponse(
            (r) =>
                r.request().method() === 'POST' &&
                new URL(r.url()).pathname.startsWith('/owner/'),
        ),
        test(p, 'confirm-access').press('Enter'),
    ]);
    stats.responses.push([new URL(response.url()).pathname, response.status()]);
    assert.ok(
        [302, 303].includes(response.status()),
        'Administrative redirect',
    );
    await dialog.waitFor({ state: 'detached' });
    assert.equal(
        await p.locator('[role=alert]:visible').count(),
        0,
        'Unexpected validation error',
    );
}
async function navigation(p, expected) {
    await p.getByTestId('assistant-open').click();
    const panel = p.getByTestId('assistant-panel');
    await panel.getByText(copy.en.ai.aiMock, { exact: true }).waitFor();
    const input = panel.locator('#assistant-input');
    await input.fill('Show navigation');
    await input.press('Enter');
    await panel
        .locator('[data-speaker=assistant]')
        .last()
        .locator('a[href="/dashboard"]')
        .waitFor();
    const paths = await panel
        .locator('[data-speaker=assistant]')
        .last()
        .locator('a')
        .evaluateAll((links) => links.map((a) => a.getAttribute('href')));
    assert.equal(paths.includes('/staff/reviews'), expected === 'staff');
    assert.equal(paths.includes('/owner/roles'), expected === 'owner');
    await p.keyboard.press('Escape');
    await panel.waitFor({ state: 'detached' });
}
async function theme(p, value) {
    await p.getByTestId('theme-switcher').first().click();
    await savePreference(
        p,
        () =>
            p
                .locator('[role=menuitemradio][data-theme="' + value + '"]')
                .click(),
        { appearance: value },
    );
}
async function appearance(p) {
    await status(p, '/owner/permissions');
    for (const locale of Object.keys(languages)) {
        if (locale !== 'en')
            await selectLanguage(p, locale, { keyboard: true });
        await p
            .getByText(copy[locale].governance.abilityViewHint, { exact: true })
            .first()
            .waitFor();
        await inspect(p, 'permissions', locale);
        if (locale === 'am') {
            await p.reload();
            await p.locator('html[lang=am]').waitFor();
            await screen(p, 'permissions-am');
        }
    }
    await selectLanguage(p, 'en');
    await theme(p, 'dark');
    await p.reload();
    await p.locator('html.dark').waitFor();
    await inspect(p, 'permissions-dark', 'en', widths);
    await screen(p, 'dark');
    for (const route of ['roles', 'staff', 'queues', 'audit']) {
        await status(p, '/owner/' + route);
        await inspect(p, 'dark-' + route);
    }
    await status(p, '/owner/permissions');
    await theme(p, 'light');
    await p.locator('html:not(.dark)').waitFor();
    await theme(p, 'system');
    await p.emulateMedia({ colorScheme: 'dark' });
    await p.locator('html.dark').waitFor();
    await p.emulateMedia({ colorScheme: 'light' });
    await p.locator('html:not(.dark)').waitFor();
    await p.getByTestId('accessibility').first().click();
    const popup = p.getByRole('dialog');
    await savePreference(p, () => field(p, 'textSize').selectOption('200'));
    for (const option of [
        'spacing',
        'contrast',
        'simplified',
        'reducedMotion',
        'emphasizeLinks',
    ]) {
        await savePreference(p, () => field(p, option).check());
    }
    await p.keyboard.press('Escape');
    await popup.waitFor({ state: 'detached' });
    await p.reload();
    await inspect(p, 'large-text', 'en', widths);
    await p.setViewportSize({ width: 320, height: 860 });
    await screen(p, 'large-text');
    await p.setViewportSize({ width: 1440, height: 920 });
    await p.getByTestId('accessibility').first().click();
    assert.equal(await field(p, 'textSize').inputValue(), '200');
    assert.ok(await field(p, 'contrast').isChecked());
    await savePreference(p, () =>
        popup.getByTestId('reset-preferences').click(),
    );
    await p.keyboard.press('Escape');
}

async function invitation(owner) {
    await status(owner, '/owner/staff');
    await test(owner, 'invite-staff').click();
    const mobile = '07' + randomInt(10000000, 99999999);
    await field(owner, 'name').fill('Invited colleague');
    await field(owner, 'mobile').fill(mobile);
    await field(owner, 'role_id').selectOption({ label: 'Profile Reviewer' });
    await field(owner, 'queue_id').selectOption({ label: 'B' });
    await confirm(owner, 'review-changes');
    await test(owner, 'cancel').waitFor();
    demo('work');
    const dev = await browser.newContext({
        baseURL: base,
        httpCredentials: {
            username: 'developer',
            password: process.env.SMS_CATCHER_PASSWORD,
        },
    });
    const response = await dev.request.get('/sms-catcher/api/messages');
    assert.equal(response.status(), 200);
    const delivered = (await response.json()).messages.filter(
        (m) => m.to === '+251' + mobile.slice(1),
    );
    assert.equal(delivered.length, 1);
    const code = delivered[0].body.match(/[a-zA-Z0-9]{32}/)?.[0];
    assert.ok(code);
    await dev.close();
    const recipient = await browser.newPage({ baseURL: base });
    recipient.setDefaultTimeout(9700);
    await status(recipient, '/staff-invitation');
    await inspect(recipient, 'invitation');
    const password = randomBytes(16).toString('hex') + '!aA1';
    for (const [key, value] of Object.entries({
        mobile,
        code,
        password,
        password_confirmation: password,
    })) {
        await field(recipient, key).fill(value);
    }
    await recipient
        .locator('form')
        .filter({ has: field(recipient, 'code') })
        .locator('[type=submit]')
        .click();
    await recipient.waitForURL(base + '/login');
    await field(recipient, 'mobile').fill(mobile);
    await field(recipient, 'password').fill(password);
    await test(recipient, 'login-button').click();
    await recipient.waitForURL(base + '/settings/security');
    await absent(recipient, 'a[href^="/staff/"],a[href^="/owner/"]');
    await recipient
        .getByRole('button', { name: copy.en.account.enable, exact: true })
        .click();
    const secret = await recipient.locator('#setup-key').inputValue();
    await recipient.locator('[role=dialog] #code').fill(totp(secret));
    await recipient
        .getByRole('button', { name: 'Confirm', exact: true })
        .click();
    await recipient
        .getByRole('button', { name: 'View backup codes', exact: true })
        .waitFor();
    await status(recipient, '/dashboard');
    await recipient.getByText('Sample B', { exact: true }).first().waitFor();
    assert.equal(
        await recipient.getByText('Sample A', { exact: true }).count(),
        0,
    );
    await recipient.close();
    console.log(
        'Local SMS invitation, password choice and mandatory authenticator enrollment passed',
    );
}

async function menu(p) {
    const collapse = p.getByRole('button', {
        name: copy.en.common.toggleSidebar,
        exact: true,
    });
    await collapse.press('Enter');
    assert.equal(await collapse.getAttribute('aria-expanded'), 'false');
    await checkTree(p, 'en', 'collapsed');
    await collapse.press('Space');
    assert.equal(await collapse.getAttribute('aria-expanded'), 'true');
    await p.setViewportSize({ width: 320, height: 860 });
    const trigger = p.getByRole('button', {
        name: copy.en.common.menu,
        exact: true,
    });
    await trigger.focus();
    await p.keyboard.press('Enter');
    const drawer = p.getByRole('dialog');
    await drawer.locator('a[href="/owner/roles"]').waitFor();
    await checkTree(p, 'en', 'drawer');
    await checkReflow(p, 'en', 'drawer');
    stats.layouts++;
    await screen(p, 'drawer');
    await p.keyboard.press('Escape');
    await drawer.waitFor({ state: 'detached' });
    await p.waitForFunction(
        () => document.activeElement?.getAttribute('aria-label') === 'Menu',
    );
    await p.setViewportSize({ width: 1440, height: 920 });
}

async function run() {
    const {
        a: { id: aId },
        b: { id: bId },
    } = fixture();
    const member = await login('member');
    await absent(member, 'a[href^="/owner/"],a[href^="/staff/"]');
    await navigation(member, null);
    await status(member, '/owner/staff', 403);
    const a = await login('a');
    await absent(a, 'a[href^="/owner/"],a[href^="/staff/"]');
    await status(a, '/owner/roles', 403);
    const b = await login('b');
    await b.getByText('Sample B', { exact: true }).first().waitFor();
    const owner = await login('owner');
    await menu(owner);
    await navigation(owner, 'owner');
    await link(owner, '/owner/roles').click();
    await test(owner, 'create-role').press('Enter');
    await field(owner, 'name').fill('Queue reviewer');
    await field(owner, 'description').fill('Check the assigned examples');
    const search = owner.locator('#permission-search');
    await search.fill('View assigned');
    await owner
        .getByRole('checkbox', { name: copy.en.workspace.selectVisible })
        .check();
    await search.clear();
    assert.equal(
        await owner.locator('[data-permission="reviews.review"]').isChecked(),
        false,
    );
    assert.ok(
        await owner
            .getByRole('checkbox', { name: copy.en.workspace.selectVisible })
            .evaluate((el) => el.indeterminate),
    );
    await owner.locator('[data-permission="reviews.review"]').press('Space');
    await inspect(owner, 'role-editor', 'en', widths);
    await screen(owner, 'role-editor');
    await confirm(owner, 'review-changes');
    await owner.waitForURL(/\/owner\/roles\/\d+$/);
    const rolePath = pathOf(owner);
    const staffPath = '/owner/staff/' + aId;
    await status(owner, '/owner/staff');
    await inspect(owner, 'people');
    await link(owner, staffPath).click();
    await test(owner, 'assign-role').click();
    await field(owner, 'role_id').selectOption({ label: 'Queue reviewer' });
    await field(owner, 'queue_id').selectOption({ label: 'A' });
    await confirm(owner, 'review-changes', 'coverage');
    await test(owner, 'revoke-assignment').waitFor();
    await inspect(owner, 'grant');
    await screen(owner, 'grant');
    console.log('Assigned role and Queue A');
    await status(a, '/dashboard');
    await navigation(a, 'staff');
    await link(a, '/staff/reviews').click();
    await a.waitForURL(base + '/staff/reviews');
    await inspect(a, 'assigned', 'en', widths);
    const sample = a.getByText('Sample A', { exact: true }).first();
    await sample.click();
    await test(a, 'check-record').waitFor();
    const record = pathOf(a);
    await screen(a, 'queue-a');
    await status(b, record, 404);
    await b
        .getByText('Sample A', { exact: true })
        .waitFor({ state: 'detached' });
    await screen(b, 'queue-denied');
    await status(owner, record, 403);
    await status(owner, staffPath);
    const tab = await a.context().newPage();
    await status(tab, record);
    await a.reload();
    await test(a, 'check-record').click();
    await a
        .getByText(copy.en.governance.eventReviewQueued, { exact: true })
        .first()
        .waitFor();
    await confirm(owner, 'revoke-assignment', 'security');
    const [stale] = await Promise.all([
        a.waitForResponse(
            (r) =>
                r.request().method() === 'POST' && r.url().endsWith('/check'),
        ),
        test(a, 'check-record').click(),
    ]);
    assert.equal(stale.status(), 404);
    await a.waitForURL(base + '/dashboard');
    await absent(a, 'a[href^="/staff/"]');
    await screen(a, 'revoked');
    await tab.bringToFront();
    await tab.evaluate(() => window.dispatchEvent(new Event('focus')));
    await tab.waitForURL(base + '/dashboard', { timeout: 18000 });
    await absent(tab, 'a[href^="/staff/"]');
    await tab.close();
    demo('work');
    await navigation(a, null);
    const [historyResponse] = await Promise.all([
        a.waitForResponse(
            (r) =>
                r.request().isNavigationRequest() &&
                r.url().endsWith('/staff/reviews'),
        ),
        a.goBack({ waitUntil: 'commit' }),
    ]);
    assert.equal(historyResponse.status(), 403);
    await a.locator('h1').waitFor();
    assert.equal(await a.getByText('Sample A', { exact: true }).count(), 0);
    await absent(a, '[data-test=check-record]');
    await status(owner, '/owner/audit');
    for (const key of [
        'eventGrantRevoked',
        'eventReviewSkipped',
        'eventReviewDenied',
    ])
        await owner
            .getByText(copy.en.governance[key], { exact: true })
            .first()
            .waitFor();
    await inspect(owner, 'audit', 'en', widths);
    await screen(owner, 'audit');
    console.log(
        'Open page, second tab, history, job and assistant denied after revocation',
    );
    await status(owner, rolePath);
    await owner.locator('[data-permission="reviews.review"]').uncheck();
    await confirm(owner, 'review-changes');
    await confirm(owner, 'archive');
    await test(owner, 'restore').waitFor();
    await confirm(owner, 'restore');
    await test(owner, 'archive').waitFor();
    await status(owner, '/owner/queues');
    await inspect(owner, 'queues');
    const assignment = owner.locator('select[name=staff_id]:visible').last();
    for (const choice of [String(bId), '']) {
        await assignment.selectOption(choice);
        await confirm(owner, 'reassign', 'coverage');
        assert.equal(await assignment.inputValue(), choice);
    }
    await status(owner, '/owner/staff/' + bId);
    await confirm(owner, 'suspend', 'security');
    await test(owner, 'reactivate').waitFor();
    await status(b, '/dashboard');
    assert.equal(pathOf(b), '/login');
    await confirm(owner, 'reactivate');
    await test(owner, 'suspend').waitFor();
    await status(b, '/dashboard');
    assert.equal(pathOf(b), '/login');
    await status(owner, '/owner/staff');
    await test(owner, 'invite-staff').click();
    await field(owner, 'name').fill('Local Invite');
    await field(owner, 'mobile').fill('07' + randomInt(10000000, 99999999));
    await confirm(owner, 'review-changes');
    await test(owner, 'cancel').waitFor();
    await confirm(owner, 'cancel', 'correction');
    await test(owner, 'cancel').waitFor({ state: 'detached' });
    await invitation(owner);
    await appearance(owner);
    assert.deepEqual(errors, []);
    recordTrees(dir, 'access');
    stats.language = switchTimings();
    writeFileSync(join(dir, 'workspace.json'), JSON.stringify(stats, null, 2), {
        mode: 0o600,
    });
    console.log(
        'Access checks passed',
        stats.layouts,
        stats.contrast,
        stats.language,
    );
}
try {
    await run();
} catch (error) {
    console.error(
        'Access check failed',
        error.name,
        error.stack
            .split('\n')
            .filter((s) => s.includes('tests/Browser/access.mjs'))
            .slice(0, 5),
        stats.responses,
        errors,
    );
    if (error.name === 'AssertionError')
        console.error('Assertion', error.message.slice(0, 310));
    process.exitCode = 1;
} finally {
    await browser.close();
}
