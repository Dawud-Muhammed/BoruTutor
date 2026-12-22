import { checkBook } from './lake.mjs';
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
import { featuredCards, publishTutors } from './directory.mjs';
import { checkTree, recordTrees } from './semantics.mjs';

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

async function homeReady(page) {
    await page.locator('#headline[lang=en]').waitFor();
    await page.locator('.student img').evaluate((image) => image.decode());
}

async function home(key, blockedArt = new Set()) {
    const p = await session(key);
    if (key === 'guest') await homeReady(p);
    p.on('console', (message) => {
        if (message.type() !== 'error') return;
        const { url, lineNumber } = message.location();
        if (blockedArt.has(url) && message.text().includes('ERR_FAILED'))
            return;
        errors.push([
            key,
            'console',
            new URL(url, p.url()).pathname,
            lineNumber,
        ]);
    });
    p.on('requestfailed', (request) => {
        if (!blockedArt.has(request.url()))
            errors.push([key, 'failed', new URL(request.url()).pathname]);
    });
    p.on('response', (response) => {
        if (response.status() >= 400 && response.status() < 500)
            errors.push([
                key,
                response.status(),
                new URL(response.url()).pathname,
            ]);
    });
    // Observe a full homepage load, including resources fetched before hydration.
    await p.goto('/');
    await homeReady(p);
    await p.locator('a[href="#main"]').press('Enter');
    await p.locator('main:focus').waitFor();
    await checkTree(p, 'en', key + '-home');
    const purchases = p.locator('footer a[href="/courses-books#my-purchases"]');
    assert.equal(await purchases.count(), Number(key === 'member'));
    if (key === 'member') {
        await purchases.press('Enter');
        await p.waitForURL('**/courses-books#my-purchases');
        await p.locator('h2#my-purchases').waitFor();
        await p.getByText(copy.en.site.siteUpcoming, { exact: true }).waitFor();
        await p.locator('header .brand').press('Enter');
        await homeReady(p);
    }
    return p;
}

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
    const cards = await featuredCards(page);
    await capture(page, 'featured');
    const profile = cards.first().locator('[data-test=find-profile]');
    const path = await profile.getAttribute('href');
    assert.match(path, /^\/tutors\/[a-f0-9-]{36}$/);
    await profile.press('Enter');
    await page.waitForURL('**' + path);
    await page
        .locator('main')
        .getByText('Hewan Tadesse', { exact: true })
        .first()
        .waitFor();
    await page.goto('/');
    await homeReady(page);
    await page.locator('.featured a[href="/tutors"]').press('Enter');
    await page.waitForURL('**/tutors');
    await page.locator('[data-test=find-card]').nth(2).waitFor();
    await page.goto('/');
    await homeReady(page);
    await page.locator('select[name=area]').selectOption('areaNationwide');
    await page.locator('a[data-subject=subjectMath]').press('Enter');
    await checkSearch(page, { format: 'formatOnline', subject: 'subjectMath' });
    await page.locator('[data-test=find-card]').nth(2).waitFor();
    await page.goto('/');
    await homeReady(page);
    await page.locator('select[name=area]').selectOption('areaBahirDar');
    await page.locator('input[name=subject]').fill('Physics');
    await page.locator('input[name=subject]').press('Enter');
    await checkSearch(page, {
        format: 'formatInPerson',
        subject: 'subjectPhysics',
        area: 'areaBahirDar',
        radius: '5',
    });
    await page.locator('[data-test=find-card]').nth(2).waitFor();
    await page.goto('/');
    await homeReady(page);
    await page.locator('.site-nav button').first().press('Enter');
    await page.locator('[role=menu] a[href="/tutors"]').press('Enter');
    await page.waitForURL('**/tutors');
    await page.goto('/');
    await homeReady(page);
    for (const locale of Object.keys(languages)) {
        if (locale !== 'en')
            await selectLanguage(page, locale, { keyboard: true });
        await page.locator('h1[lang=' + locale + ']').waitFor();
        assert.equal(await cards.count(), 3);
        assert.match(await cards.first().innerText(), /250 ETB/);
        assert.ok(
            (await cards.first().innerText()).includes(
                copy[locale].support.subjectMath,
            ),
        );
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
        'Public directory, featured profiles, nearby and online results passed',
        layoutChecks,
        'plus 84 explicit theme checks',
    );
}

async function checkSearch(page, expected) {
    await page.waitForURL((url) => url.pathname === '/tutors');
    await page.locator('[data-test=find-results]').waitFor();
    assert.deepEqual(
        Object.fromEntries(new URL(page.url()).searchParams),
        expected,
    );
    assert.equal(await page.locator('[data-test=find-error]').count(), 0);
}

async function guest() {
    const blockedArt = new Set();
    const p = await home('guest', blockedArt);
    await p.locator('[data-test=empty-directory]').waitFor();
    assert.equal(await p.locator('[data-test=find-card]').count(), 0);
    assert.doesNotMatch(
        await p.locator('body').innerText(),
        /Dawit Alemu|Sara Ahmed|Samuel Bekele|450 ETB/,
    );
    await capture(p, 'public-light');
    await checkBook(p);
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
    await p.getByRole('dialog').locator('a[href="/tutors"]').waitFor();
    await p.keyboard.press('Escape');
    await p.locator('.site-mobile:focus').waitFor();
    const input = p.locator('input[name=subject]');
    const area = p.locator('select[name=area]');
    await input.fill('No matching course');
    await p.getByText(copy.en.site.siteNoMatches).waitFor();
    await input.press('Enter');
    await checkSearch(p, { q: 'No matching course' });
    await p.locator('[data-test=find-empty]').waitFor();
    await p.goto('/');
    await homeReady(p);
    await input.fill('0.12345, 0.76543');
    await input.press('Enter');
    await p.getByText(copy.en.search.dsKeyword).waitFor();
    assert.equal(new URL(p.url()).search, '');
    await input.fill('phy');
    await input.press('ArrowDown');
    await input.press('Enter');
    assert.equal(await input.inputValue(), 'Physics');
    assert.equal(await area.inputValue(), '');
    await area.selectOption('areaNationwide');
    await selectLanguage(p, 'am', { keyboard: true });
    await p.locator('h1[lang=am]').waitFor();
    assert.equal(await area.inputValue(), 'areaNationwide');
    await p.reload();
    await p.locator('h1[lang=am]').waitFor();
    await capture(p, 'amharic');
    await selectLanguage(p, 'en', { keyboard: true });
    await p.locator('h1[lang=en]').waitFor();
    for (const id of ['online', 'inPerson']) {
        await p.locator(`footer a[href="/#${id}"]`).press('Enter');
        await p.locator(`h2#${id}:focus`).waitFor();
    }
    await p
        .locator('footer a[href="/find-work#sell-your-service"]')
        .press('Enter');
    await p.waitForURL('**/find-work#sell-your-service');
    await p.locator('h2#sell-your-service').waitFor();
    await p.locator('[data-test=work-results]').waitFor();
    await p.locator('[data-test=work-empty]').waitFor();
    assert.equal(
        await p.getByText(copy.en.site.siteUpcoming, { exact: true }).count(),
        0,
    );
    await p.locator('header .brand').press('Enter');
    await homeReady(p);
    for (const route of [
        'how-it-works',
        'faq',
        'about',
        'contact',
        'volunteer',
        'find-work',
        'courses-books',
        'login',
        'register',
    ]) {
        await p
            .locator('a[href="/' + route + '"]:visible')
            .first()
            .press('Enter');
        await p.waitForURL('**/' + route);
        await p.locator('#headline').waitFor({ state: 'detached' });
        await p.locator('main h1').first().waitFor();
        if (route === 'faq') {
            const summary = p.locator('summary').first();
            await summary.press('Enter');
            await p.locator('details[open]').first().waitFor();
        }
        await p.locator('header .brand').press('Enter');
        await p.waitForURL(process.env.APP_URL + '/');
        await homeReady(p);
    }
    await p.route('**/images/student-*.webp', (route) => {
        blockedArt.add(route.request().url());
        return route.abort();
    });
    await p.reload();
    await p.locator('.site-hero').waitFor();
    await p.locator('.student').waitFor({ state: 'detached' });
    assert.ok(blockedArt.size);
    await p.locator('[data-subject=subjectPhysics]').press('Enter');
    await checkSearch(p, { subject: 'subjectPhysics' });
    await p.context().close();
    console.log(
        'Guest navigation, keyboard search, mobile drawer, art fallback and localization passed',
    );
}

async function signedIn(key) {
    const p = await home(key);
    await p.locator('[data-test=notifications-button]').press('Enter');
    await p
        .locator('[data-test=notifications-preview]')
        .getByText(copy.en.notifications.inboxEmpty, { exact: true })
        .waitFor();
    await p.keyboard.press('Escape');
    await p.locator('[data-test=notifications-button]:focus').waitFor();
    await p.getByRole('button', { name: 'Menu', exact: true }).press('Enter');
    await p.locator('[role=menu] a[href="/dashboard"]').press('Enter');
    await p.waitForURL('**/dashboard');
    await p.locator('#headline').waitFor({ state: 'detached' });
    await p.locator('header .brand').press('Enter');
    await homeReady(p);
    await p.setViewportSize({ width: 390, height: 844 });
    await p.locator('.site-mobile').press('Enter');
    const drawer = p.getByRole('dialog');
    const link = (path) => drawer.locator('a[href="' + path + '"]');
    await link('/dashboard').waitFor();
    assert.equal(await link('/owner/content').count(), Number(key === 'owner'));
    assert.equal(
        await link('/owner/commission').count(),
        Number(key === 'owner'),
    );
    assert.equal(await link('/staff/reviews').count(), Number(key === 'b'));
    if (key === 'owner') {
        await link('/owner/content').press('Enter');
        await p.locator('[data-test=content-headline]').waitFor();
    } else if (key === 'b') {
        await link('/staff/reviews').press('Enter');
        await p.getByText('Sample B', { exact: true }).first().waitFor();
        assert.equal(await p.getByText('Sample A', { exact: true }).count(), 0);
    }
    await p.context().close();
    console.log(
        'Homepage notifications, dashboard and mobile navigation passed',
        key,
    );
}

try {
    await guest();
    publishTutors();
    await directory();
    for (const key of ['member', 'b', 'owner']) await signedIn(key);
    const stress = await session();
    const cards = await featuredCards(stress);
    await stress.evaluate(() => {
        document.querySelector('[data-test=hero-headline]').textContent =
            'Lesson'.repeat(8);
        document.querySelector(
            '.site-nav a[href="/courses-books"]',
        ).textContent = 'Learning materials for Ethiopia';
    });
    assert.equal(
        await cards
            .first()
            .locator('strong.text-warning, .lucide-star')
            .count(),
        0,
    );
    for (const width of widths) {
        await stress.setViewportSize({ width, height: 900 });
        await checkReflow(stress, 'en', 'long publication at ' + width);
    }
    assert.deepEqual(errors, []);
    recordTrees(dir, 'public');
    console.log('Long copy and unrated verified profiles passed');
} finally {
    await browser.close();
}
