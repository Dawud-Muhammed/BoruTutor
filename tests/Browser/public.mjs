import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { join } from 'node:path';
import { workspaceAccounts, workspaceSession } from './accounts.mjs';
import { setTheme } from './accessibility.mjs';
import { copy, languages, selectLanguage } from './language.mjs';
import {
    inspectLocalized,
    layoutChecks,
    widths,
    checkReflow,
} from './layout.mjs';
import { illustrate } from './directory.mjs';
import { recordTrees } from './semantics.mjs';

const { chromium } = createRequire(import.meta.url)(
    process.env.PLAYWRIGHT_PATH || 'playwright',
);
const accounts = workspaceAccounts();
const browser = await chromium.launch();
const errors = [];
const dir = process.env.EVIDENCE_DIR;
const session = (key = 'guest') =>
    workspaceSession(browser, errors, accounts, key);
const full = { width: 1536, height: 1024 };

async function capture(page, name, viewport = full) {
    await page.setViewportSize(viewport);
    await page.evaluate(async () => {
        window.scrollTo({ top: 0, behavior: 'instant' });
        await document.fonts.ready;
        await document.querySelector('.student img').decode();
    });
    await page.screenshot({
        path: join(dir, name + '.png'),
        animations: 'disabled',
    });
}
async function directory() {
    const page = await session();
    await page.setViewportSize(full);
    const cards = await illustrate(page);
    await capture(page, 'reference-fixture');
    for (const locale of Object.keys(languages)) {
        if (locale !== 'en')
            await selectLanguage(page, locale, { keyboard: true });
        await page.locator('h1[lang=' + locale + ']').waitFor();
        assert.equal(await cards.count(), 3);
        assert.ok((await cards.first().innerText()).includes('450 ETB'));
        await inspectLocalized(page, locale, 'directory', dir);
        await setTheme(page, locale, 'system', 'dark');
        for (const width of widths) {
            await page.setViewportSize({ width, height: 900 });
            await checkReflow(page, locale, 'explicit dark');
        }
        await setTheme(page, locale, 'dark', 'light');
        for (const width of widths) {
            await page.setViewportSize({ width, height: 900 });
            await checkReflow(page, locale, 'explicit light');
        }
        await setTheme(page, locale, 'light', 'system');
    }
    await page.context().close();
    console.log(
        'Fixture-only directory passed',
        layoutChecks,
        'plus 84 explicit theme checks',
    );
}

async function guest() {
    const p = await session();
    await p.locator('[data-test=empty-directory]').waitFor();
    assert.equal(
        await p.locator('[data-test=tutor-card],a[href*="/tutors"]').count(),
        0,
    );
    assert.doesNotMatch(
        await p.locator('body').innerText(),
        /Dawit Alemu|Sara Ahmed|Samuel Bekele|450 ETB/,
    );
    await capture(p, 'public-light');
    await p.emulateMedia({ colorScheme: 'dark' });
    await p.locator('html.dark').waitFor();
    await capture(p, 'public-dark');
    await p.emulateMedia({ colorScheme: 'light' });
    await p.locator('html:not(.dark)').waitFor();
    await capture(p, 'mobile', { width: 390, height: 844 });
    const menu = p.getByRole('button', { name: 'Menu', exact: true });
    await menu.press('Enter');
    await p
        .getByRole('dialog')
        .getByRole('link', { name: 'Volunteer' })
        .waitFor();
    await p.keyboard.press('Escape');
    await p.locator('.site-mobile:focus').waitFor();
    const input = p.locator('input[name=subject]');
    const area = p.locator('select[name=area]');
    await input.fill('No matching course');
    await p.getByText(copy.en.site.siteNoMatches).waitFor();
    await input.press('Enter');
    await p.getByText(copy.en.site.siteChoose).waitFor();
    await input.fill('phy');
    await input.press('ArrowDown');
    await input.press('Enter');
    assert.equal(await input.inputValue(), 'Physics');
    assert.equal(await area.inputValue(), 'areaBahirDar');
    await area.selectOption('areaNationwide');
    await p.locator('button[data-subject=subjectMath]').press('Enter');
    await p.locator('input[name=subject]:focus').waitFor();
    assert.equal(await input.inputValue(), 'Mathematics');
    assert.equal(await area.inputValue(), 'areaNationwide');
    await input.press('Enter');
    await p.getByText(copy.en.site.siteUnavailable).waitFor();
    await selectLanguage(p, 'am', { keyboard: true });
    await p.locator('h1[lang=am]').waitFor();
    assert.equal(await area.inputValue(), 'areaNationwide');
    await p.reload();
    await p.locator('h1[lang=am]').waitFor();
    await capture(p, 'amharic');
    await selectLanguage(p, 'en', { keyboard: true });
    await p.locator('h1[lang=en]').waitFor();
    for (const route of [
        'how-it-works',
        'faq',
        'about',
        'contact',
        'login',
        'register',
    ]) {
        await p
            .locator('a[href="/' + route + '"]:visible')
            .first()
            .press('Enter');
        await p.waitForURL('**/' + route);
        await p.locator('main h1').first().waitFor();
        if (route === 'faq') {
            const summary = p.locator('summary').first();
            await summary.press('Enter');
            await p.locator('details[open]').first().waitFor();
        }
        await p.locator('header .brand').press('Enter');
        await p.waitForURL(process.env.APP_URL + '/');
        await p.locator('#headline[lang=en]').waitFor();
    }
    await p.route('**/images/student-*.webp', (r) => r.abort());
    await p.reload();
    await p.locator('.site-hero').waitFor();
    await p.locator('.student').waitFor({ state: 'detached' });
    await p.locator('[data-subject=subjectPhysics]').press('Enter');
    assert.equal(await input.inputValue(), 'Physics');
    await p.context().close();
    console.log(
        'Guest navigation, keyboard search, mobile drawer, art fallback and localization passed',
    );
}

async function member() {
    const p = await session('member');
    await p.goto('/');
    await p.locator('[data-test=notifications-button]').press('Enter');
    await p.locator('[data-test=notifications-preview]').waitFor();
    await p.keyboard.press('Escape');
    await p.locator('[data-test=notifications-button]:focus').waitFor();
    await p.getByRole('button', { name: 'Menu', exact: true }).press('Enter');
    await p.locator('[role=menu] a[href="/dashboard"]').press('Enter');
    await p.waitForURL('**/dashboard');
    await p.locator('header .brand').press('Enter');
    await p.locator('h1[lang=en]').waitFor();
    await p.context().close();
    console.log('Member notifications, account menu and dashboard passed');
}

try {
    await directory();
    await guest();
    await member();
    const stress = await session();
    const cards = await illustrate(stress, true);
    assert.equal(
        await cards
            .first()
            .locator('strong.text-warning, button, a, [role=img]')
            .count(),
        0,
    );
    for (const width of widths) {
        await stress.setViewportSize({ width, height: 900 });
        await checkReflow(stress, 'en', 'long publication at ' + width);
    }
    assert.deepEqual(errors, []);
    recordTrees(dir, 'public');
    console.log('Long copy, unrated and unlinked profile passed');
} finally {
    await browser.close();
}
