import assert from 'node:assert/strict';
import { totp } from './totp.mjs';
import { execFileSync } from 'node:child_process';
import { randomBytes, randomInt } from 'node:crypto';

export function workspaceAccounts() {
    assert.equal(process.env.APP_URL, 'http://localhost:8014');
    assert.equal(process.env.DB_DATABASE, 'borututor_test');
    assert.equal(process.env.DB_USERNAME, 'borututor_test');
    assert.equal(process.env.AI_FAKE, 'true');
    assert.ok(!process.env.OPENAI_API_KEY);
    const start = randomInt(100000, 999999);
    const prefix = '+2519' + randomInt(1000000, 9999999);
    const names = {
        member: 'Demo Member',
        a: 'Staff A',
        b: 'Staff B',
        owner: 'Platform Owner',
    };
    const rows = Object.fromEntries(
        Object.entries(names).map(([key, name], i) => [
            key,
            {
                id: start + i,
                name,
                mobile: prefix + i,
                password: randomBytes(16).toString('hex') + '!aA1',
                secret: Array.from(
                    randomBytes(32),
                    (byte) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[byte % 32],
                ).join(''),
            },
        ]),
    );
    execFileSync(
        'php',
        ['artisan', 'test', 'tests/Browser/WorkspaceAccountsTest.php'],
        {
            env: {
                ...process.env,
                APP_ENV: 'testing',
                SMS_CATCHER_ENABLED: 'false',
                BROWSER_ACCOUNTS: JSON.stringify(rows),
            },
            stdio: 'pipe',
            timeout: 45000,
        },
    );
    return rows;
}

export function work() {
    execFileSync(
        'php',
        ['artisan', 'queue:work', 'database', '--stop-when-empty', '--sleep=1'],
        { stdio: 'pipe', timeout: 45000 },
    );
}

export async function workspaceSession(
    browser,
    errors,
    accounts,
    key,
    hasTouch = false,
) {
    const base = process.env.APP_URL;
    assert.equal(base, 'http://localhost:8014');
    const context = await browser.newContext({
        baseURL: base,
        hasTouch,
        viewport: { width: 1440, height: 920 },
    });
    const p = await context.newPage();
    p.setDefaultTimeout(10000);
    p.setDefaultNavigationTimeout(30000);
    p.on('pageerror', (error) => errors.push(error.name));
    p.on('response', (response) => {
        if (response.status() >= 500) errors.push(response.status());
    });
    await p.route('**/*', (r) =>
        new URL(r.request().url()).origin === base ? r.continue() : r.abort(),
    );
    const account = accounts[key];
    const login = await p.goto(account ? '/login' : '/');
    assert.equal(login.status(), 200);
    assert.ok(
        (await p.context().cookies()).some(
            (c) => c.name === process.env.SESSION_COOKIE,
        ),
    );
    if (key === 'guest') return p;
    await p.locator('[name=mobile]').fill(account.mobile);
    await p.locator('[name=password]').fill(account.password);
    await p.locator('[data-test=login-button]').press('Enter');
    if (key !== 'member') {
        await p.waitForURL(base + '/two-factor-challenge');
        const code = p.locator('[name=code]:visible');
        await code.fill(totp(account.secret));
        await p
            .locator('form')
            .filter({ has: code })
            .locator('[type=submit]')
            .press('Enter');
    }
    await p.waitForURL(base + '/dashboard');
    await p.locator('main h1').first().waitFor();
    return p;
}

export function revokeProfileAccess(accounts) {
    assert.equal(process.env.PROFILE_ACCOUNTS, '1');
    assert.equal(process.env.DB_DATABASE, 'borututor_test');
    execFileSync(
        'php',
        ['artisan', 'test', 'tests/Browser/RevokeProfileAccessTest.php'],
        {
            env: {
                ...process.env,
                APP_ENV: 'testing',
                BROWSER_STAFF: String(accounts.b.id),
                BROWSER_OWNER: String(accounts.owner.id),
            },
            stdio: 'pipe',
            timeout: 45000,
        },
    );
}

export async function throttleMobile(page) {
    const client = await page.context().newCDPSession(page);
    await client.send('Network.enable');
    await client.send('Network.emulateNetworkConditions', {
        offline: false,
        latency: 125,
        downloadThroughput: 400000,
        uploadThroughput: 100000,
    });
    await page.emulateMedia({ reducedMotion: 'reduce' });
}
