import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { workspaceAccounts, workspaceSession, work } from './accounts.mjs';
import { choose, copy, currentLanguage } from './language.mjs';

const accounts = workspaceAccounts();
const { chromium } = createRequire(import.meta.url)(
    process.env.PLAYWRIGHT_PATH || 'playwright',
);
const browser = await chromium.launch();
const errors = [];

async function guidance(page, guide, question) {
    await page.getByTestId('assistant-open').press('Enter');
    const panel = page.getByTestId('assistant-panel');
    const draft = panel.locator('#assistant-input');
    await draft.fill(copy.en.ai[question]);
    await draft.press('Enter');
    await panel
        .locator('[data-speaker=assistant]')
        .filter({ hasText: copy.en.ai[guide] })
        .last()
        .waitFor();
    await draft.fill('Inspect my certificate');
    await draft.press('Enter');
    await panel
        .getByText(copy.en.ai.aiProfileRefusal, { exact: true })
        .waitFor();
    assert.equal(await draft.inputValue(), '');
}

async function writing(member) {
    await member.goto('/profile/tutor');
    const biography = member.locator('#pr-biography');
    const field = member.locator('#pr-headline');
    await biography.fill('i teach mathematics');
    await field.fill('Separate draft');
    const dialog = member.getByRole('dialog');
    const ask = dialog.locator('[data-test=writing-request-bio]');
    const apply = dialog.locator('[data-test=writing-apply-bio]');
    const selection = dialog.locator('textarea').first();
    await member.locator('[data-test=writing-bio]').press('Enter');
    await selection.fill('Inspect my certificate');
    await ask.press('Enter');
    await dialog
        .getByText(copy.en.ai.aiProfileRefusal, { exact: true })
        .waitFor();
    assert.equal(await apply.count(), 0);
    await selection.fill('i teach mathematics');
    const request = member.waitForRequest('**/profile/writing');
    await ask.press('Enter');
    const selected = (await request).postDataJSON();
    assert.deepEqual(Object.keys(selected).sort(), [
        'consent',
        'field',
        'locale',
        'requestId',
        'selection',
    ]);
    assert.equal(selected.selection, 'i teach mathematics');
    await apply.waitFor();
    const proposal = dialog.locator('textarea').last();
    assert.equal(await proposal.inputValue(), 'I teach mathematics.');
    assert.equal(await biography.inputValue(), 'i teach mathematics');
    await proposal.fill('I teach geometry.');
    await apply.press('Enter');
    await dialog.waitFor({ state: 'detached' });
    assert.equal(await biography.inputValue(), 'I teach geometry.');
    assert.equal(await field.inputValue(), 'Separate draft');
    await member.locator('[data-test=writing-headline]').press('Enter');
    await selection.fill('another headline');
    await dialog.locator('[data-test=writing-request-headline]').press('Enter');
    await dialog.locator('[data-test=writing-apply-headline]').waitFor();
    await member.keyboard.press('Escape');
    await dialog.waitFor({ state: 'detached' });
    assert.equal(await field.inputValue(), 'Separate draft');
    await member
        .locator('main button[type=button]')
        .filter({ hasText: copy.en.common.cancel })
        .first()
        .click();
    await member.waitForFunction(
        () => document.querySelector('#pr-biography')?.value === '',
    );
    await guidance(member, 'aiTutorGuide', 'aiTutorQuestion');
}

function publishSample() {
    execFileSync(
        'php',
        ['artisan', 'test', 'tests/Browser/ProfileAiTutorTest.php'],
        {
            env: {
                ...process.env,
                APP_ENV: 'testing',
                SMS_CATCHER_ENABLED: 'false',
                BROWSER_PROFILE_MEMBER: String(accounts.member.id),
            },
            stdio: 'pipe',
            timeout: 45000,
        },
    );
}

async function translation(member) {
    await member.goto('/profile/tutor');
    const url = await member
        .locator('section[aria-labelledby="pr-public"] a[href^="/tutors/"]')
        .getAttribute('href');
    assert.match(url, /^\/tutors\/[0-9a-f-]{36}$/);
    await member.goto('/profile/preview');
    assert.equal(await member.locator('[data-test=translate-bio]').count(), 0);
    const guest = await workspaceSession(browser, errors, accounts, 'guest');
    const requests = [];
    guest.on('request', (request) => {
        if (
            request.url().endsWith(url + '/translation') &&
            request.method() === 'POST'
        )
            requests.push(request.postDataJSON());
    });
    await guest.goto(url);
    await choose(guest, 'am');
    await currentLanguage(guest, 'am');
    const button = guest.locator('[data-test=translate-bio]');
    await button.waitFor();
    const original = guest.getByText(
        'Hana teaches mathematics. A lesson costs 250 ETB.',
        { exact: true },
    );
    const translated = guest.getByText(/Hana ሒሳብ .*250 ETB/);
    await original.waitFor();
    assert.equal(requests.length, 0);
    const pending = guest.waitForResponse(
        (r) =>
            r.url().endsWith(url + '/translation') &&
            r.request().method() === 'POST',
    );
    await button.press('Enter');
    assert.equal((await (await pending).json()).status, 'pending');
    assert.equal(requests.length, 1);
    assert.deepEqual(Object.keys(requests[0]).sort(), [
        'field',
        'locale',
        'retry',
        'version',
    ]);
    work();
    await translated.waitFor();
    await guest
        .getByText(copy.am.ai.translationSimulated, { exact: true })
        .waitFor();
    await button.press('Enter');
    await original.waitFor();
    await button.press('Enter');
    await translated.waitFor();
    assert.equal(requests.length, 1);
    await choose(guest, 'en');
    await currentLanguage(guest, 'en');
    await original.waitFor();
    assert.equal(requests.length, 1);
}

try {
    const member = await workspaceSession(browser, errors, accounts, 'member');
    await writing(member);
    publishSample();
    await translation(member);
    const reviewer = await workspaceSession(browser, errors, accounts, 'b');
    await reviewer.goto('/staff/verifications');
    await guidance(reviewer, 'aiReviewerGuide', 'aiHelpQuestion');
    assert.deepEqual(errors, []);
    console.log(
        'Profile proposals, scoped help, refusals, public translation and original recovery passed.',
    );
} finally {
    await browser.close();
}
