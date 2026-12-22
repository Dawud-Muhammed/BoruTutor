import assert from 'node:assert/strict';
import { savePreference, setTheme } from './accessibility.mjs';
import { checkContrast } from './contrast.mjs';
import { copy, languages, selectLanguage } from './language.mjs';
import { checkReflow } from './layout.mjs';
import { checkTree } from './semantics.mjs';

const desktop = { width: 1536, height: 1024 };
const item = (page, name) => page.locator('[data-test="' + name + '"]');
const top = (page) => page.evaluate(() => window.scrollTo(0, 0));

async function check(page) {
    const locale = await page.locator('html').getAttribute('lang');
    const label = 'Find work ' + page.viewportSize().width;
    await checkReflow(page, locale, label);
    await checkTree(page, locale, label);
    await checkContrast(page, label);
    assert.ok(
        !(await page.locator('main').innerText()).includes(
            copy[locale].common.failed,
        ),
    );
}

async function textSize(page, textSize) {
    await page.getByTestId('accessibility').first().press('Enter');
    const dialog = page.getByRole('dialog');
    await savePreference(
        page,
        () =>
            dialog
                .locator('select[name=textSize]')
                .selectOption(String(textSize)),
        { textSize },
    );
    await page.keyboard.press('Escape');
    await dialog.waitFor({ state: 'detached' });
    await page.locator('[data-testid=accessibility]:focus').waitFor();
    await page.locator('html[data-text-size="' + textSize + '"]').waitFor();
}

async function matrix(page, capture) {
    let previous = 'system';
    const keyboard = await page.evaluate(() => !navigator.maxTouchPoints);
    for (const [index, locale] of Object.keys(languages).entries()) {
        if (index) await selectLanguage(page, locale, { keyboard });
        const theme = ['light', 'dark', 'system'][index % 3];
        await setTheme(page, locale, previous, theme);
        previous = theme;
        await item(page, 'work-results')
            .filter({
                hasText: copy[locale].work.workCount
                    .replace(':count', '')
                    .trim(),
            })
            .waitFor();
        for (const width of [320, 375, 390, 768, 1024, 1280, 1536, 1920]) {
            await page.setViewportSize({
                width,
                height: width < 500 ? 844 : 1024,
            });
            await top(page);
            await check(page);
            if (index === 0 && width === 390) {
                await capture(page, 'work-mobile');
                await item(page, 'work-filters').press('Enter');
                await item(page, 'work-apply').waitFor();
                await check(page);
                await capture(page, 'work-drawer');
                await page.keyboard.press('Escape');
                await page.getByRole('dialog').waitFor({ state: 'detached' });
            }
            if (width === 1536 && locale === 'am')
                await capture(page, 'work-amharic');
            if (width === 1536 && locale === 'so')
                await capture(page, 'work-dark');
        }
        await page.setViewportSize({ width: 320, height: 900 });
        await textSize(page, 200);
        await check(page);
        if (index === 0) {
            await page.setViewportSize(desktop);
            await top(page);
            await check(page);
            await capture(page, 'work-large');
        }
        await textSize(page, 100);
        await page.setViewportSize(desktop);
        await page.locator('.site-nav a[href="/find-work"]:visible').waitFor();
        console.log(
            'Find work',
            locale,
            theme,
            '8 widths and 200% text passed',
        );
    }
    await selectLanguage(page, 'en', { keyboard: true });
}

async function apply(page, names) {
    for (const name of names) await item(page, 'work-' + name).press('Space');
    await item(page, 'work-apply').press('Enter');
    await item(page, 'work-apply').waitFor({ state: 'detached' });
}

async function search(page, capture) {
    const card = item(page, 'work-card');
    const detail = item(page, 'work-detail').first();
    await apply(page, ['posted-student']);
    assert.equal(await card.count(), 6);
    assert.equal(await card.locator('.work-badge.guardian').count(), 0);
    await apply(page, ['posted-student', 'posted-guardian']);
    assert.equal(await card.locator('.work-badge.guardian').count(), 6);
    await item(page, 'find-page-2').press('Enter');
    await page.locator('[data-test=find-page-2][aria-current=page]').waitFor();
    const listing = page.url();
    const href = await detail.getAttribute('href');
    await detail.press('Enter');
    await item(page, 'work-show').waitFor();
    await check(page);
    assert.equal(new URL(page.url()).pathname, href);
    await item(page, 'work-back').press('Enter');
    await page.waitForURL(listing);
    await page.locator('[data-test=find-page-2][aria-current=page]').waitFor();
    await page.locator('[data-test=work-detail]:focus').waitFor();
    assert.ok(await detail.evaluate((a) => a === document.activeElement));
    assert.equal(await detail.getAttribute('href'), href);
    await card.first().locator('[data-test=availability]').waitFor();
    assert.ok(await item(page, 'work-posted-guardian').isChecked());
    await apply(page, ['unit-week', 'format-formatInPerson']);
    const badges = await card.locator('.work-badge.guardian').count();
    assert.ok(badges > 0);
    assert.equal(
        await card
            .filter({ hasText: 'Bahir Dar' })
            .filter({ hasText: '/ week' })
            .count(),
        badges,
    );
    assert.equal(await item(page, 'work-chip').count(), 3);
    await item(page, 'work-chip').last().press('Enter');
    await item(page, 'work-chip').nth(2).waitFor({ state: 'detached' });
    await item(page, 'work-reset').press('Enter');
    await page.waitForURL('**/find-work');
    await item(page, 'find-work-sort').selectOption('oldest');
    await page.waitForURL((url) => url.searchParams.get('sort') === 'oldest');
    await item(page, 'find-q').fill('NoSuchTutorial');
    // A dropped response should leave the safe draft available for a retry.
    const interrupted = (url) =>
        url.pathname === '/find-work' &&
        url.searchParams.get('q') === 'NoSuchTutorial';
    await page.route(
        interrupted,
        (route) => route.abort('internetdisconnected'),
        { times: 1 },
    );
    await Promise.all([
        page.waitForEvent('requestfailed', (req) =>
            interrupted(new URL(req.url())),
        ),
        item(page, 'work-search').press('Enter'),
    ]);
    await page.locator('[data-test=work-search]:enabled').waitFor();
    assert.equal(await item(page, 'find-q').inputValue(), 'NoSuchTutorial');
    await item(page, 'work-search').press('Enter');
    await item(page, 'work-empty').waitFor();
    await top(page);
    await check(page);
    await capture(page, 'work-empty');
    await item(page, 'work-clear').press('Enter');
    await page.waitForURL('**/find-work');
    await item(page, 'find-q').fill('11.712,37.492');
    await item(page, 'work-search').press('Enter');
    await item(page, 'work-error').waitFor();
    assert.equal(new URL(page.url()).search, '');
    await item(page, 'find-q').fill('quadratic');
    await item(page, 'work-grade').selectOption('gradeTen');
    await item(page, 'work-format').selectOption('formatOnline');
    await item(page, 'work-search').press('Enter');
    await item(page, 'work-results')
        .filter({ hasText: copy.en.work.workOne })
        .waitFor();
    await item(page, 'work-send').press('Enter');
    await item(page, 'work-show').waitFor();
    await check(page);
    await page.locator('h1').click();
    await capture(page, 'work-show');
    await selectLanguage(page, 'am');
    const translate = item(page, 'translate-brief');
    if (process.env.AI_TRANSLATION_ENABLED === 'true') {
        assert.equal(process.env.AI_FAKE, 'true');
        const [response] = await Promise.all([
            page.waitForResponse(
                (r) =>
                    r.request().method() === 'POST' &&
                    r.url().endsWith('/translation'),
            ),
            translate.press('Enter'),
        ]);
        assert.ok(response.ok());
        assert.deepEqual(response.request().postDataJSON(), {
            locale: 'am',
            field: 'brief',
            version: 1,
            retry: false,
        });
        await page
            .getByText('እባክዎ በካሬ እኩልታዎች ላይ ይርዱኝ።', { exact: true })
            .waitFor();
        await translate.press('Enter');
    }
    await page
        .getByText('Please help with quadratic equations.', { exact: true })
        .waitFor();
    await selectLanguage(page, 'en');
    await item(page, 'save-work-login').press('Enter');
    await page.waitForURL('**/login');
}

async function savedWork(session) {
    const member = await session('sami');
    await member.goto('/find-work?q=quadratic');
    const detail = await item(member, 'work-detail').getAttribute('href');
    await member
        .locator('[data-test=save-work][aria-pressed=false]')
        .press('Enter');
    await member.locator('[data-test=save-work][aria-pressed=true]').waitFor();
    const publisher = await session('hana');
    await publisher.goto(detail);
    await publisher
        .locator('[data-test=save-work][aria-pressed=false]')
        .waitFor();
    await publisher.goto('/saved-work');
    await publisher
        .getByText(copy.en.work.workSavedEmpty, { exact: true })
        .waitFor();
    await member.goto('/saved-work');
    await member.locator('[data-test=save-work][aria-pressed=true]').waitFor();
    assert.equal(
        await item(member, 'work-detail').getAttribute('href'),
        detail,
    );
    await check(member);
    await item(member, 'work-detail').press('Enter');
    await item(member, 'work-show').waitFor();
    await item(member, 'work-back').press('Enter');
    await member.waitForURL('**/saved-work');
    await item(member, 'save-work').press('Space');
    await member
        .getByText(copy.en.work.workSavedEmpty, { exact: true })
        .waitFor();
    await member.locator('main a[href="/find-work"]').press('Enter');
    await member.waitForURL('**/find-work');
    assert.equal(
        await item(member, 'save-work').first().getAttribute('aria-pressed'),
        'false',
    );
    console.log(
        'Private request bookmark, publisher isolation, details return and removal passed',
    );
}

export async function work(page, capture, session) {
    await page.setViewportSize(desktop);
    await page.goto('/');
    await item(page, 'work-preview').waitFor();
    assert.equal(
        await item(page, 'work-preview').locator('article').count(),
        3,
    );
    await item(page, 'work-all').click();
    await item(page, 'work-card').nth(5).waitFor();
    await page
        .locator('.site-nav a[href="/find-work"][aria-current=page]')
        .waitFor();
    await top(page);
    await check(page);
    assert.equal(
        await item(page, 'work-results').innerText(),
        '24 tutoring requests',
    );
    const rows = await item(page, 'work-card').evaluateAll((cards) =>
        cards.map((c) => c.getBoundingClientRect().top),
    );
    assert.equal(new Set(rows).size, 2);
    await capture(page, 'work-desktop');
    const pageButton = await item(page, 'find-page-4').boundingBox();
    assert.ok(
        pageButton.y + pageButton.height <= 1024,
        'Pagination in first desktop viewport',
    );
    await matrix(page, capture);
    await search(page, capture);
    await savedWork(session);
    console.log(
        'Find work home, filters, ordering, paging, details, return, privacy, guest intent and localized search passed',
    );
}
