import assert from 'node:assert/strict';
import { mkdirSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { workspaceSession } from './accounts.mjs';
import { savePreference, setTheme } from './accessibility.mjs';
import { checkContrast } from './contrast.mjs';
import { languages, selectLanguage, copy } from './language.mjs';
import { checkReflow } from './layout.mjs';
import { checkTree } from './semantics.mjs';
import { journeys } from './search.mjs';
import { privateList } from './discovery-private.mjs';
import { revoke } from './discovery-revoke.mjs';
import { discoveryAI } from './discovery-ai.mjs';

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
const item = (page, name) => page.locator('[data-test="' + name + '"]');
const mapFile = /\/assets\/map-(?!pin-)[\w-]+\.js$/;
let checks = 0,
    contrast = 0,
    blocked = 0;

async function session(name) {
    const key = name === 'guest' || accounts[name]?.secret ? name : 'member';
    const page = await workspaceSession(
        browser,
        errors,
        { [key]: accounts[name] },
        key,
        narrow,
    );
    page.setDefaultTimeout(14000);
    page.on('console', (msg) => {
        if (msg.type() !== 'error') return;
        const url = msg.location().url;
        if (narrow && mapFile.test(url)) return;
        if (
            /\/tutors\/(search|compare)$/.test(url) &&
            /(404|419|422|429)/.test(msg.text())
        )
            return;
        errors.push('console ' + new URL(url || page.url()).pathname);
    });
    page.on('requestfailed', (r) => {
        if (narrow && mapFile.test(r.url())) return;
        if (r.failure()?.errorText !== 'net::ERR_ABORTED')
            errors.push(r.resourceType());
    });
    await page.setViewportSize(viewport);
    if (narrow) {
        await page.route(mapFile, (r) => {
            blocked++;
            return r.abort();
        });
        await page.emulateMedia({ reducedMotion: 'reduce' });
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
    await page.goto('/tutors');
    await item(page, 'find-card').nth(5).waitFor();
    if (narrow) {
        await page
            .locator(
                'html[data-text-size="200"][data-contrast=true][data-reduced-motion=true]',
            )
            .waitFor();
        assert.equal(await page.getByTestId('assistant-open').count(), 0);
    }
    return page;
}
async function check(page) {
    const locale = await page.locator('html').getAttribute('lang');
    const screen =
        new URL(page.url()).pathname + ' @ ' + page.viewportSize().width;
    const fallback = copy[locale].common.failed;
    if (fallback)
        assert.ok(
            !(await page.locator('main').innerText()).includes(fallback),
            'Missing label on ' + screen,
        );
    await checkReflow(page, locale, screen);
    await checkTree(page, locale, screen);
    contrast += await checkContrast(page, screen);
    checks++;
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
async function guest() {
    const page = await session('guest');
    await page.goto('/');
    const input = page.locator('input[name=subject]');
    await input.fill('Mathematics');
    await page.locator('select[name=area]').selectOption('areaNationwide');
    await input.press('Enter');
    await page.waitForURL(
        (url) =>
            url.searchParams.get('subject') === 'subjectMath' &&
            url.searchParams.get('format') === 'formatOnline',
    );
    const path = await item(page, 'find-profile').first().getAttribute('href');
    await item(page, 'save-login').first().press('Enter');
    await page.waitForURL('**/login');
    await page.locator('[name=mobile]').fill(accounts.member.mobile);
    await page.locator('[name=password]').fill(accounts.member.password);
    await item(page, 'login-button').press('Enter');
    await page.waitForURL('**' + path);
    assert.equal(
        await item(page, 'save-tutor').getAttribute('aria-pressed'),
        'false',
    );
    await page.context().close();
    console.log(
        'Homepage search and guest save intent returned to one profile without writing',
    );
}
async function composition(page) {
    const rects = await item(page, 'find-card').evaluateAll((cards) =>
        cards.map((c) => c.getBoundingClientRect().y),
    );
    assert.equal(rects.length, 6);
    assert.equal(new Set(rects).size, 2);
    await item(page, 'map-expand').waitFor();
    await page.waitForFunction(
        () => document.querySelectorAll('.find-card img').length === 6,
    );
    await capture(page, 'desktop');
    assert.equal(
        await page
            .locator('.find-choice')
            .filter({ has: item(page, 'find-grade') })
            .locator('span')
            .first()
            .innerText(),
        copy.en.family.familyGrade,
    );
    assert.equal(await item(page, 'find-sort').inputValue(), 'relevant');
    assert.ok(
        !(await page.locator('main').innerText()).includes(
            copy.en.common.failed,
        ),
    );
    await page.locator('.site-nav button[aria-current=page]').waitFor();
    await check(page);
    await item(page, 'map-expand').press('Enter');
    await item(page, 'map-areaBahirDar').waitFor();
    await check(page);
    await capture(page, 'map');
    const [response] = await Promise.all([
        page.waitForResponse((r) => r.url().endsWith('/tutors/search')),
        item(page, 'map-areaBahirDar').press('Enter'),
    ]);
    const { tutors } = await response.json();
    await page.waitForURL(
        (url) => url.searchParams.get('area') === 'areaBahirDar',
    );
    await item(page, 'map-expand').press('Enter');
    for (const area of [
        'areaBahirDar',
        'areaAirport',
        'areaStadium',
        'areaUniversity',
    ]) {
        const count = tutors.filter((tutor) => tutor.place === area).length;
        assert.equal(
            await item(page, 'map-' + area)
                .locator('span')
                .innerText(),
            String(count),
        );
    }
    await page.keyboard.press('Escape');
    await page.getByRole('dialog').waitFor({ state: 'detached' });
    await page.goto('/tutors?volunteer=1');
    await item(page, 'find-empty').waitFor();
    await check(page);
    await capture(page, 'empty');
    await page.goto('/tutors');
    console.log(
        'Two rows of three cards, map interaction and page counts passed',
    );
}
async function matrix(page) {
    let previous = 'system';
    for (const [i, locale] of Object.keys(languages).entries()) {
        if (i) await selectLanguage(page, locale, { keyboard: true });
        const theme = ['light', 'dark', 'system'][i % 3];
        await setTheme(page, locale, previous, theme);
        previous = theme;
        assert.equal(
            await page.locator('main h1').innerText(),
            copy[locale].discovery.findTitle,
        );
        for (const width of [320, 375, 390, 768, 1024, 1280, 1536, 1920]) {
            await page.setViewportSize({
                width,
                height: width < 500 ? 844 : 1024,
            });
            if (i === 0 || width === 1536)
                await capture(page, locale + '-' + width);
            await check(page);
            if (width === 390 && !i) {
                await item(page, 'find-filters').press('Enter');
                await item(page, 'map-expand').waitFor();
                await check(page);
                await capture(page, 'drawer');
                await page.keyboard.press('Escape');
                await page.getByRole('dialog').waitFor({ state: 'detached' });
            }
        }
        console.log(locale, theme, 'eight widths');
    }
    await selectLanguage(page, 'en', { keyboard: true });
    await page.setViewportSize(viewport);
}
async function leaderSearch() {
    const leader = await session('sami');
    await leader.goto('/saved-tutors');
    await leader
        .getByText(copy.en.market.savedEmpty, { exact: true })
        .waitFor();
    await leader.goto(
        '/tutors?subject=subjectPhysics&area=areaBahirDar&radius=5',
    );
    await item(leader, 'find-more').locator('summary').press('Enter');
    await item(leader, 'find-support-supportText').press('Space');
    const [filtered] = await Promise.all([
        leader.waitForResponse((response) =>
            response.url().endsWith('/tutors/search'),
        ),
        item(leader, 'find-apply').press('Enter'),
    ]);
    const body = await filtered.json();
    assert.ok(
        body.total > 0 &&
            body.tutors.every((row) =>
                row.accommodation.includes('supportText'),
            ),
    );
    await leader.context().close();
}

async function verify(name, run) {
    try {
        await run();
        console.log(name, 'passed');
    } catch (error) {
        console.error(name, error);
        errors.push(name);
    }
}

try {
    const page = await session('hana');
    if (!narrow) await verify('Composition', () => composition(page));
    else await capture(page, 'contrast');
    await verify('Search', async () => {
        await page.goto('/tutors');
        await journeys({ page, narrow, capture, check });
    });
    await verify('Saved and compared', async () => {
        const other = await session('guardian');
        await privateList({ page, other, check, capture, narrow });
    });
    if (narrow) assert.ok(blocked > 0);
    else {
        await verify('Guest', guest);
        await verify('Study group leader', leaderSearch);
        await verify('Assistant', async () => {
            await page.goto('/tutors');
            await discoveryAI({ page, capture, check });
        });
        await verify('Revocation', async () => {
            await revoke({
                page,
                reviewer: await session('tutor-reviewer'),
                check,
                capture,
            });
        });
        await verify('Responsive views', async () => {
            await page.goto('/tutors');
            await matrix(page);
        });
    }
    assert.deepEqual(errors, []);
    console.log(
        checks,
        'reflow and accessibility trees,',
        contrast,
        'contrast samples,',
        blocked,
        'blocked map requests',
    );
} finally {
    await browser.close();
}
