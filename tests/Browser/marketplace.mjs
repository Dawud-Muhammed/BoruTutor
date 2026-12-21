import assert from 'node:assert/strict';
import { mkdirSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { throttleMobile, workspaceSession } from './accounts.mjs';
import { savePreference } from './accessibility.mjs';
import { checkContrast } from './contrast.mjs';
import { copy } from './language.mjs';
import { checkReflow } from './layout.mjs';
import { checkTree } from './semantics.mjs';
import { work } from './find-work.mjs';
import { requestEditor } from './request-editor.mjs';
import { negotiations } from './negotiation.mjs';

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
const narrow = process.env.AI_ASSISTANT_ENABLED === 'false';
const viewport = narrow
    ? { width: 320, height: 900 }
    : { width: 1536, height: 1024 };

const pages = new Map();
async function session(name) {
    if (pages.has(name) && !pages.get(name).isClosed()) return pages.get(name);
    const key = name === 'guest' || accounts[name]?.secret ? name : 'member';
    if (key !== 'guest') assert.ok(accounts[name], name);
    const page = await workspaceSession(
        browser,
        errors,
        { [key]: accounts[name] },
        key,
        narrow,
    );
    pages.set(name, page);
    page.setDefaultTimeout(14000);
    await page.setViewportSize(viewport);
    if (narrow && key !== 'guest') {
        await throttleMobile(page);
        await page.getByTestId('accessibility').first().press('Enter');
        const modal = page.getByRole('dialog');
        for (const key of ['contrast', 'reducedMotion']) {
            const toggle = modal.locator('input[name="' + key + '"]');
            if (!(await toggle.isChecked()))
                await savePreference(page, () => toggle.press('Space'), {
                    [key]: true,
                });
        }
        const size = modal.locator('select[name=textSize]');
        if ((await size.inputValue()) !== '200')
            await savePreference(page, () => size.selectOption('200'), {
                textSize: 200,
            });
        await page.keyboard.press('Escape');
        await modal.waitFor({ state: 'detached' });
    }

    return page;
}
async function check(page) {
    const locale = await page.locator('html').getAttribute('lang');
    const label = 'Marketplace ' + page.viewportSize().width;
    await checkReflow(page, locale, label);
    await checkTree(page, locale, label);
    await checkContrast(page, label);
    assert.ok(
        !(await page.locator('main').innerText()).includes(
            copy[locale].common.failed,
        ),
    );
    if (narrow)
        assert.equal(await page.getByTestId('assistant-open').count(), 0);
}
async function capture(page, name) {
    const directory = process.env.EVIDENCE_DIR;
    if (!directory) return;
    mkdirSync(directory, { recursive: true, mode: 0o700 });
    await page.evaluate(async () => {
        await document.fonts.ready;
        await Promise.all(
            Array.from(document.images)
                .filter((i) => i.complete)
                .map((i) => i.decode().catch(() => {})),
        );
    });
    await page.screenshot({
        path: join(directory, name + '.png'),
        animations: 'disabled',
    });
}

async function guidance(page) {
    await page.goto('/find-work');
    if (narrow) {
        assert.equal(await page.getByTestId('assistant-open').count(), 0);
        return;
    }
    await page.getByTestId('assistant-open').press('Enter');
    const panel = page.getByTestId('assistant-panel');
    const input = panel.locator('#assistant-input');
    const replies = panel.locator('[data-speaker=assistant]');
    async function ask(message) {
        const reply = replies.nth(await replies.count());
        await input.fill(message);
        await input.press('Enter');
        await reply.waitFor();
        return reply;
    }
    const match = await ask('Find Physics tutoring requests in Bahir Dar.');
    await match
        .locator('a[href^="/find-work/"]')
        .filter({ hasText: 'Physics' })
        .first()
        .waitFor();
    for (const request of [
        'Publish my tutoring request',
        'Hire this tutor',
        'Reveal a competing bid',
    ]) {
        const reply = await ask(request);
        await reply
            .getByText(copy.en.marketplace.jobsBoundary, { exact: true })
            .waitFor();
        assert.equal(await reply.locator('a').count(), 0);
        assert.equal(await panel.getByTestId('assistant-confirm').count(), 0);
    }
    await page.keyboard.press('Escape');
    await panel.waitFor({ state: 'detached' });
    console.log('Public assistant search and three refusals passed');
}

try {
    await work(await session('guest'), capture, session);
    await guidance(await session('hana'));
    const requests = await requestEditor(session, capture);
    assert.ok(requests.math);
    console.log('Student, guardian and group publication passed');
    await negotiations({
        id: requests.math,
        session,
        check,
        capture,
        narrow,
        errors,
    });
    assert.deepEqual(errors, []);
} finally {
    await browser.close();
}
