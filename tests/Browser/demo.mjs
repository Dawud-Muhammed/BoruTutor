import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { workspaceSession } from './accounts.mjs';

assert.equal(process.env.APP_ENV, 'testing');
assert.equal(process.env.DB_DATABASE, 'borututor_test');
assert.equal(process.env.DB_USERNAME, 'borututor_test');
assert.equal(process.env.AI_FAKE, 'true');
assert.ok(!process.env.OPENAI_API_KEY);
const accounts = JSON.parse(
    readFileSync(
        join(dirname(process.env.MEDIA_ROOT), 'accounts.json'),
        'utf8',
    ),
);
const { chromium } = createRequire(import.meta.url)(
    process.env.PLAYWRIGHT_PATH || 'playwright',
);
const browser = await chromium.launch();
const errors = [];

async function login(scenario) {
    const account = accounts[scenario];
    const key = account.secret ? scenario : 'member';
    const p = await workspaceSession(browser, errors, { [key]: account }, key);
    p.on('console', (message) => {
        if (message.type() === 'error') errors.push('console error');
    });
    p.on('requestfailed', (request) => {
        if (request.failure()?.errorText !== 'net::ERR_ABORTED')
            errors.push('failed ' + request.resourceType());
    });
    return p;
}

async function visit(page, path) {
    const response = await page.goto(path);
    assert.equal(response.status(), 200);
    await page.locator('main h1').first().waitFor();
}

try {
    const member = await login('member');
    await visit(member, '/profile');
    assert.equal((await member.request.get('/owner/content')).status(), 403);

    const tutor = await login('hybrid');
    await visit(tutor, '/profile/tutor');
    const link = tutor.locator('main a[href^="/tutors/"]');
    const publicPath = await link.getAttribute('href');
    assert.match(publicPath, /^\/tutors\//);
    await visit(member, publicPath);
    await member
        .locator('[data-test="public-tutor"]')
        .getByText(accounts.hybrid.name)
        .first()
        .waitFor();

    const owner = await login('owner');
    await visit(owner, '/owner/content');
    const basic = await login('basic-reviewer');
    const staff = await login('tutor-reviewer');
    for (const p of [basic, staff]) {
        await visit(p, '/staff/verifications?status=pending');
        const names = await p
            .locator('[data-test="open-verification"] bdi')
            .allInnerTexts();
        assert.ok(
            names.includes(
                accounts[p === basic ? 'basic-pending' : 'tutor-pending'].name,
            ),
        );
        assert.ok(
            !names.includes(
                accounts[p === basic ? 'tutor-pending' : 'basic-pending'].name,
            ),
        );
        assert.equal((await p.request.get('/owner/content')).status(), 403);
    }
    await staff
        .locator('[data-test="open-verification"]')
        .filter({ hasText: accounts['tutor-pending'].name })
        .first()
        .click();
    const evidence = await staff
        .locator('[data-test="open-evidence"]')
        .getAttribute('href');
    assert.equal((await staff.request.get(evidence)).status(), 200);
    for (const p of [member, tutor, basic, owner]) {
        assert.equal(
            (await p.request.get(evidence)).status(),
            p === basic ? 404 : 403,
        );
    }

    const revoked = await login('revoked-staff');
    assert.equal(
        (await revoked.request.get('/staff/verifications')).status(),
        403,
    );
    assert.deepEqual(errors, []);
    console.log(
        'Six demo sign-ins passed with published tutor, reviewer scopes, evidence privacy and Owner checks.',
    );
} finally {
    await browser.close();
}
