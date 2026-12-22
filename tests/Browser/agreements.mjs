import assert from 'node:assert/strict';
import { mkdirSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { workspaceSession } from './accounts.mjs';
import { savePreference } from './accessibility.mjs';
import { checkContrast } from './contrast.mjs';
import { copy } from './language.mjs';
import { checkReflow } from './layout.mjs';
import { checkTree } from './semantics.mjs';
import { authorize, find, stale } from './agreement-stale.mjs';
import {
    assistant,
    commission,
    concurrent,
    interrupted,
    wallet,
} from './agreement-integrity.mjs';
import { monthly } from './agreement-pattern.mjs';
import { hourly, roster, support, weekly } from './agreement-journeys.mjs';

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
const dir = process.env.EVIDENCE_DIR;
if (dir) mkdirSync(dir, { recursive: true, mode: 0o700 });

async function session(name) {
    const key = accounts[name]?.secret ? name : 'member';
    assert.ok(accounts[name], name);
    const page = await workspaceSession(
        browser,
        errors,
        { [key]: accounts[name] },
        key,
        narrow,
    );
    page.setDefaultTimeout(14000);
    if (narrow) {
        await page.setViewportSize({ width: 320, height: 900 });
        await page.getByTestId('accessibility').first().press('Enter');
        const dialog = page.getByRole('dialog');
        for (const key of [
            'contrast',
            'reducedMotion',
            'spacing',
            'simplified',
        ]) {
            const control = dialog.locator('input[name=' + key + ']');
            if (!(await control.isChecked()))
                await savePreference(page, () => control.press('Space'), {
                    [key]: true,
                });
        }
        const size = dialog.locator('select[name=textSize]');
        if ((await size.inputValue()) !== '200')
            await savePreference(page, () => size.selectOption('200'), {
                textSize: 200,
            });
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'detached' });
    }
    return page;
}

async function inspect(page, name) {
    const locale = await page.locator('html').getAttribute('lang');
    if (dir) {
        await page.evaluate(async (scroll) => {
            await document.fonts.ready;
            if (scroll) window.scrollTo(0, 0);
        }, !name.startsWith('repeat-'));
        await page.screenshot({
            path: join(dir, 'agreement-' + name + '.png'),
            animations: 'disabled',
        });
        if (narrow && ['b17-en', 'stale-conflict', 'monthly'].includes(name)) {
            const section =
                name === 'stale-conflict'
                    ? 'section[data-test=agreement-changes]'
                    : '[data-test=agreement-price]';
            await page.locator(section).screenshot({
                path: join(dir, 'agreement-' + name + '-detail.png'),
                animations: 'disabled',
            });
        }
    }
    await checkReflow(page, locale, name);
    await checkTree(page, locale, name);
    await checkContrast(page, name);
    assert.ok(
        !(await page.locator('main').innerText()).includes(
            copy[locale].common.failed,
        ),
    );
    if (narrow)
        assert.equal(await page.getByTestId('assistant-open').count(), 0);
}

try {
    const hana = await session('hana');
    const tutor = await session('hybrid');
    const guardian = await session('guardian');
    const sami = await session('sami');
    const context = { hana, tutor, guardian, sami, accounts, inspect, narrow };
    await authorize(tutor, await find(tutor, 'B-17'), accounts.hybrid.password);
    await authorize(
        guardian,
        await find(guardian, 'Family practice'),
        accounts.guardian.password,
    );
    await hourly(context);
    console.log(
        'A, B, F: selected hire, 90 minutes at 400 ETB, draft, confirmation, linked guardian refusal',
    );
    await monthly(context, browser, errors, dir);
    console.log(
        'Repeating Mondays and Wednesdays, eight lessons, seven after exclusion and eight on restoration, server amounts checked',
    );
    const b17 = await weekly(context);
    console.log(
        'C, L, M: matching 800 ETB agreement, calendar, keyboard, six languages, reflow and contrast',
    );
    await assistant(context);
    console.log(
        narrow
            ? 'N: assistant absent'
            : 'N: authorized stored explanation and refusal',
    );
    await stale(hana, tutor, {
        pause: (name, page) => inspect(page, 'stale-' + name),
    });
    console.log('D: old acceptance refused, matching revision 2 accepted');
    await roster(context);
    console.log(
        'G, H: mixed grades, per-person pricing, group leader authority',
    );
    await support(context);
    console.log('I: sharing and withdrawing agreed support');
    await concurrent(context);
    console.log(
        'K: two HTTP sessions blocked on the same PostgreSQL request. Two acceptances and one finalization.',
    );
    await interrupted(context);
    console.log(
        'O: lost response, repeated acceptance and replay with unique effects',
    );
    await wallet(context, b17);
    console.log(
        'J: changed destination blocked stale terms and preserved B-17',
    );
    await commission(context, await session('owner'), b17);
    console.log(
        'E: Owner terms validation, 8% sample, historical 5%, monthly separate lessons',
    );
    assert.deepEqual(errors, []);
} finally {
    await browser.close();
}
