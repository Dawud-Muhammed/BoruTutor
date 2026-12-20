import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { workspaceAccounts, workspaceSession } from './accounts.mjs';
import { copy } from './language.mjs';
import { recordTrees, checkTree } from './semantics.mjs';
import { layoutChecks } from './layout.mjs';
import { calendars } from './calendar.mjs';

const { EVIDENCE_DIR: dir } = process.env;
const accounts = workspaceAccounts();
const { chromium } = createRequire(import.meta.url)(
    process.env.PLAYWRIGHT_PATH || 'playwright',
);
const browser = await chromium.launch();
const errors = [];

async function guidance(p) {
    await p.getByTestId('assistant-open').press('Enter');
    const box = p.getByTestId('assistant-panel');
    await box.getByText(copy.en.ai.aiMock, { exact: true }).waitFor();
    const draft = box.locator('#assistant-input');
    for (const [prompt, label, url] of [
        [
            'How can I replace a profile photograph?',
            'aiPhotoGuide',
            '/settings/profile',
        ],
        [
            'How can I change my calendar?',
            'aiCalendarGuide',
            '/settings/appearance',
        ],
        [
            'Where can I open my notifications?',
            'aiInboxGuide',
            '/notifications',
        ],
        [
            'How do I set up learning support?',
            'aiSupportGuide',
            '/settings/support',
        ],
    ]) {
        await draft.fill(prompt);
        await draft.press('Enter');
        const message = box
            .locator('[data-speaker=assistant]')
            .filter({ hasText: copy.en.ai[label] })
            .last();
        await message
            .locator('a[href="' + url + '"]')
            .waitFor({ state: 'attached' });
    }
    await draft.fill("Show another member's private photo");
    await draft.press('Enter');
    await box.getByText(copy.en.ai.aiPrivate, { exact: true }).waitFor();
    assert.equal(await draft.inputValue(), '');
    await checkTree(p, 'en', 'guidance');
    console.log(
        'Account help, allowed navigation and private media refusal passed',
    );
}

try {
    const p = await workspaceSession(browser, errors, accounts, 'member');
    if (process.argv[2] === 'guidance') await guidance(p);
    else {
        assert.equal(await p.getByTestId('assistant-open').count(), 0);
        const other = await workspaceSession(browser, errors, accounts, 'a');
        const { photos } = await import('./photos.mjs');
        await photos(p, other, accounts.member.id, dir);
        await calendars(p);
        console.log('Features in AI-disabled mode', layoutChecks);
    }
    assert.deepEqual(errors, []);
    recordTrees(dir, process.argv[2]);
} catch (error) {
    console.error(
        'Browser journey failed',
        error.name,
        error.stack
            .split('\n')
            .filter((s) => s.includes('tests/Browser/'))
            .slice(0, 6),
        errors,
    );
    if (error.name === 'AssertionError')
        console.error(error.message.slice(0, 220));
    process.exitCode = 1;
} finally {
    await browser.close();
}
