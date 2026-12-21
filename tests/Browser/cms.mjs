import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { join } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import { work, workspaceAccounts, workspaceSession } from './accounts.mjs';
import { savePreference, setTheme } from './accessibility.mjs';
import { checkBrand, stageBrand } from './branding.mjs';
import { copy, languages, selectLanguage } from './language.mjs';
import { checkReflow } from './layout.mjs';
import { audit, confirm, control, post, simulated, submit } from './owner.mjs';
import { checkTree, recordTrees } from './semantics.mjs';

assert.equal(process.env.AI_FAKE, 'true');
assert.ok(simulated);
const { chromium } = createRequire(import.meta.url)(
    process.env.PLAYWRIGHT_PATH || 'playwright',
);
const accounts = workspaceAccounts();
const browser = await chromium.launch();
const errors = [];
const session = (key) => workspaceSession(browser, errors, accounts, key);
const dir = process.env.EVIDENCE_DIR;
const record = process.env.CMS_RECORD === '1';
const locales = Object.keys(languages);
const targets = locales.slice(1);
const edit = '/owner/content';
const draft = edit + '?locale=en';
const original = Object.fromEntries(
    locales.map((l) => [l, copy[l].published.headline]),
);
const changed = { en: 'Discover the right tutor.' };
let start = 0;
async function show(title, ms = 1250) {
    if (!record) return;
    console.log(title, Math.round(performance.now() - start));
    await delay(ms);
}
async function center(el) {
    await el.evaluate((e) =>
        e.scrollIntoView({ block: 'center', behavior: 'instant' }),
    );
}
async function disclosure(page, name, open = true) {
    const panel = control(page, name + '-panel');
    if ((await panel.evaluate((el) => el.open)) !== open)
        await panel.locator(':scope > summary').press('Enter');
    assert.equal(await panel.evaluate((el) => el.open), open);
    return panel;
}
async function headline(page, value) {
    const text = control(page, 'hero-headline');
    await text.filter({ hasText: value }).waitFor();
    assert.equal((await text.innerText()).trim(), value);
}
async function saveEnglish(page, text, version) {
    const field = control(page, 'content-headline');
    await center(field);
    await field.focus();
    await show('Edit English', 850);
    await field.fill(text);
    await show('Private change');
    await submit(page, control(page, 'content-save'), edit + '/en/draft');
    await control(page, 'content-version')
        .filter({ hasText: String(version) })
        .waitFor();
    const panel = await disclosure(page, 'translation');
    for (const l of targets)
        assert.ok(
            (await control(page, 'review-' + l).innerText()).includes(
                'Outdated · 1',
            ),
            l,
        );
    await center(control(page, 'review-ti'));
    await show('Five outdated');
    return panel;
}
async function translate(page) {
    await control(page, 'translation-request').press('Enter');
    const button = control(page, 'translation-confirm');
    await button.waitFor();
    await show('Explicit confirmation');
    const [response] = await Promise.all([
        page.waitForResponse(
            (r) =>
                r.request().method() === 'POST' &&
                new URL(r.url()).pathname === edit + '/translations',
        ),
        button.press('Enter'),
    ]);
    assert.equal(response.status(), 200);
    assert.deepEqual(
        response.request().postDataJSON().fields,
        Object.fromEntries(targets.map((l) => [l, ['headline']])),
    );
    assert.deepEqual(
        Object.keys((await response.json()).suggestions).sort(),
        [...targets].sort(),
    );
    work();
    for (const l of targets) {
        await control(page, 'review-' + l).press('Enter');
        assert.equal(
            await control(page, 'review-field').inputValue(),
            'headline',
        );
        const result = control(page, 'translation-result');
        await result.waitFor();
        changed[l] = (await result.innerText()).trim();
        assert.ok(changed[l] && changed[l] !== changed.en);
        const section = control(page, 'translation-review');
        await center(section);
        if (l === 'am') {
            await checkTree(page, 'en', 'cms-compare');
            await section.screenshot({
                path: join(dir, 'compare-amharic.png'),
                animations: 'disabled',
            });
        }
        await show('Suggestion ' + l, l === 'am' ? 2000 : 480);
        const state = control(page, 'translation-state');
        await submit(
            page,
            control(page, 'translation-apply'),
            edit + '/review',
        );
        await state.filter({ hasText: copy.en.cms.cmsMachine }).waitFor();
        if (l === 'am') {
            const correction = 'ለእርስዎ የሚስማማውን አስተማሪ ያግኙ።';
            assert.notEqual(correction, changed[l]);
            changed[l] = correction;
            await center(section);
            await show('Machine draft');
            await control(page, 'translation-text').fill(correction);
            await show('Correction', 1750);
            await submit(
                page,
                control(page, 'translation-edit'),
                edit + '/review',
            );
            await state.filter({ hasText: copy.en.cms.cmsManual }).waitFor();
            await show('Owner reviewed');
        } else {
            await submit(
                page,
                control(page, 'translation-keep'),
                edit + '/review',
            );
            await state.filter({ hasText: copy.en.cms.cmsReviewed }).waitFor();
        }
    }
    await disclosure(page, 'translation', false);
}
async function publish(page, owner, guest) {
    const panel = await disclosure(page, 'release');
    await control(page, 'release-brand').press('Space');
    await center(panel);
    await show('Ready for release');
    for (const l of locales) {
        const link = control(page, 'group-preview-' + l);
        const href = await link.getAttribute('href');
        assert.match(href, /branding=3/);
        assert.equal((await owner.goto(href)).status(), 200);
        await headline(owner, changed[l]);
        assert.equal(await owner.getByTestId('assistant-open').count(), 0);
    }
    await guest.reload();
    await headline(guest, original.en);
    await checkBrand(guest, false);
    await center(control(page, 'release-all'));
    await show('Include branding');
    await confirm(page, 'release-all', edit + '/release');
    await control(page, 'release-undo').waitFor();
    await page.goto('/');
    await headline(page, changed.en);
    await show('Published English', 2000);
    await selectLanguage(page, 'am', { keyboard: true });
    await headline(page, changed.am);
    await show('Published Amharic', 2300);
}
async function visitors(guest, values, branded) {
    await guest.reload();
    for (const code of locales) {
        if (code !== 'en')
            await selectLanguage(guest, code, { keyboard: true });
        await headline(guest, values[code]);
        await checkBrand(guest, branded);
    }
    await selectLanguage(guest, 'en', { keyboard: true });
}
async function inspect(owner) {
    let theme = 'system';
    for (const locale of locales) {
        console.log('Checking CMS language', locale);
        if (locale !== 'en')
            await selectLanguage(owner, locale, { keyboard: true });
        for (const panel of ['translation', 'release', 'branding'])
            await disclosure(owner, panel);
        assert.equal(
            await control(owner, 'content-headline').inputValue(),
            'Meet your next tutor.',
        );
        await checkTree(owner, locale, 'cms-editor');
        for (const mode of ['light', 'dark', 'system']) {
            await setTheme(owner, locale, theme, mode);
            theme = mode;
            for (const width of [320, 375, 768, 1024, 1280, 1536]) {
                await owner.setViewportSize({ width, height: 980 });
                await checkReflow(owner, locale, 'cms ' + mode + ' ' + width);
            }
        }
    }
    await selectLanguage(owner, 'en', { keyboard: true });
    await owner.getByTestId('accessibility').first().press('Enter');
    const size = owner.getByRole('dialog').locator('select[name=textSize]');
    await savePreference(owner, () => size.press('End'), { textSize: 200 });
    await owner.keyboard.press('Escape');
    await owner.getByRole('dialog').waitFor({ state: 'detached' });
    await owner.locator('[data-testid=accessibility]:focus').waitFor();
    await owner.setViewportSize({ width: 320, height: 920 });
    await checkReflow(owner, 'en', 'cms enlarged');
    await owner.setViewportSize({ width: 1440, height: 920 });
}
async function journey(owner, guest) {
    // The recording context starts after MFA and never visits a sign-in or identity page.
    const baseURL = process.env.APP_URL;
    const viewport = { width: 1440, height: 946 };
    const ctx = await browser.newContext({
        baseURL,
        viewport,
        storageState: await owner.context().storageState(),
        ...(record ? { recordVideo: { dir, size: viewport } } : {}),
    });
    await ctx.route('**/*', (r) =>
        new URL(r.request().url()).origin === baseURL
            ? r.continue()
            : r.abort(),
    );
    const page = await ctx.newPage();
    page.setDefaultTimeout(12000);
    page.on('pageerror', (e) => errors.push(e.name));
    page.on('console', (e) => {
        if (e.type() === 'error') errors.push('console error');
    });
    page.on('response', (r) => {
        if (r.status() >= 400) errors.push(r.status());
    });
    page.on('requestfailed', (r) => {
        if (r.failure()?.errorText !== 'net::ERR_ABORTED')
            errors.push(r.resourceType());
    });
    start = performance.now();
    await page.goto('/');
    await headline(page, original.en);
    await show('Original homepage', 1800);
    await page.goto(draft);
    await saveEnglish(page, changed.en, 2);
    await translate(page);
    await publish(page, owner, guest);
    const video = page.video();
    await ctx.close();
    if (video) {
        await video.saveAs(join(dir, 'cms.webm'));
        await video.delete();
    }
}
try {
    const guest = await session('guest');
    const owner = await session('owner');
    await owner.goto(draft);
    await stageBrand(owner, guest);
    console.log('Three private assets staged');
    await journey(owner, guest);
    await visitors(guest, changed, true);
    console.log('Six public languages and branding checked');
    await owner.goto(draft);
    await selectLanguage(owner, 'en', { keyboard: true });
    await saveEnglish(owner, 'Meet your next tutor.', 4);
    await inspect(owner);
    await disclosure(owner, 'release');
    await confirm(owner, 'release-undo', edit + '/release');
    await visitors(guest, original, false);
    await audit(owner, 'eventContentRestored');
    const member = await session('member');
    for (const action of ['review', 'release', 'translations'])
        assert.equal(
            (await post(member, edit + '/' + action, {})).status(),
            403,
            action,
        );
    assert.deepEqual(errors, []);
    recordTrees(dir, 'cms');
    console.log(
        'CMS review, 108 responsive checks, zoom, restore, audit and denials passed. AI simulated.',
    );
} catch (error) {
    console.error(
        'CMS failed',
        error.name,
        error.stack
            .split('\n')
            .filter((s) => s.includes('tests/Browser/'))
            .slice(0, 6),
        errors,
    );
    if (error.name === 'AssertionError' || error.name === 'TimeoutError')
        console.error(error.message.slice(0, 280));
    process.exitCode = 1;
} finally {
    await browser.close();
}
