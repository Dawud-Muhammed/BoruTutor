import assert from 'node:assert/strict';
import { join } from 'node:path';
import {
    copy,
    currentLanguage,
    languages,
    selectLanguage,
} from './language.mjs';
import { checkReflow } from './layout.mjs';
import { checkTree, tabTo } from './semantics.mjs';

const switches = [
    'contrast',
    'reducedMotion',
    'spacing',
    'emphasizeLinks',
    'simplified',
];
const themes = ['light', 'dark', 'system'];
const themeButton = (page) => page.getByTestId('theme-switcher').first();
const preferencesButton = (page) => page.getByTestId('accessibility').first();
const dialog = (page) => page.getByRole('dialog', { name: /\S/ });
const checkbox = (page, name) =>
    dialog(page).locator('input[name="' + name + '"]');
const size = (page) => dialog(page).locator('select[name=textSize]');
const calendar = (page) => dialog(page).locator('select[name=calendar]');
const changeTimes = [];
const isPreference = (request) =>
    request.method() === 'PATCH' &&
    new URL(request.url()).pathname === '/preferences';

export async function savePreference(page, change, expected) {
    const writes = [];
    const record = (request) => {
        if (isPreference(request)) writes.push(request);
    };
    page.on('request', record);
    try {
        const [response] = await Promise.all([
            page.waitForResponse((r) => isPreference(r.request())),
            change(),
        ]);
        assert.ok(response.ok(), 'Saving display preferences failed');
        const { preferences } = await response.json();
        assert.equal(writes.length, 1);
        assert.ok(writes[0].headers()['x-preference-scope']);
        if (expected) {
            assert.deepEqual(writes[0].postDataJSON(), expected);
            for (const [key, value] of Object.entries(expected)) {
                assert.equal(preferences[key], value);
            }
        }
        return writes[0];
    } finally {
        page.off('request', record);
    }
}

async function themeMenu(page, locale, selected) {
    const trigger = themeButton(page);
    await trigger.focus();
    await trigger.press('Enter');
    await page.locator('[role=menuitemradio]:focus').waitFor();
    for (const theme of themes) {
        const choice = page.getByRole('menuitemradio', {
            name: copy[locale].common[theme],
            exact: true,
        });
        assert.equal(await choice.getAttribute('data-theme'), theme);
        assert.equal(
            await choice.getAttribute('aria-checked'),
            String(theme === selected),
        );
    }
}

async function closePopup(page, testId) {
    await page.keyboard.press('Escape');
    await page.locator('[data-testid="' + testId + '"]:focus').waitFor();
}

async function resolved(page, dark) {
    await page.locator(dark ? 'html.dark' : 'html:not(.dark)').waitFor();
    assert.equal(
        await page.evaluate(
            () => getComputedStyle(document.documentElement).colorScheme,
        ),
        dark ? 'dark' : 'light',
    );
}

export async function setTheme(page, locale, previous, next) {
    await themeMenu(page, locale, previous);
    const choices = page.locator('[role=menuitemradio][data-theme]');
    const order = await choices.evaluateAll((items) =>
        items.map((item) => item.dataset.theme),
    );
    await page.keyboard.press('Home');
    await page.locator('[data-theme="' + order[0] + '"]:focus').waitFor();
    for (const option of order.slice(1, order.indexOf(next) + 1)) {
        await page.keyboard.press('ArrowDown');
        await page.locator('[data-theme="' + option + '"]:focus').waitFor();
    }
    const start = performance.now();
    const request = await savePreference(
        page,
        () => page.keyboard.press('Enter'),
        { appearance: next },
    );
    await choices.first().waitFor({ state: 'detached' });
    await page.locator('[data-testid=theme-switcher]:focus').waitFor();
    changeTimes.push(Math.round(performance.now() - start));
    return request;
}

async function openPreferences(page) {
    await preferencesButton(page).focus();
    await preferencesButton(page).press('Enter');
    const modal = dialog(page);
    await modal.waitFor();
    await modal.locator(':focus').waitFor();
    assert.equal(
        await modal.getByRole('checkbox', { name: /\S/ }).count(),
        switches.length,
    );
    assert.equal(await modal.getByRole('combobox', { name: /\S/ }).count(), 2);
    assert.deepEqual(
        await calendar(page)
            .locator('option')
            .evaluateAll((options) => options.map((o) => o.value)),
        ['gregorian', 'ethiopian'],
    );
    assert.deepEqual(
        await size(page)
            .locator('option')
            .evaluateAll((options) => options.map((o) => Number(o.value))),
        [100, 125, 150, 175, 200],
    );
}

async function toggle(page, key) {
    const control = checkbox(page, key);
    assert.equal(await control.isChecked(), false);
    await control.focus();
    await savePreference(page, () => page.keyboard.press('Space'), {
        [key]: true,
    });
    assert.ok(await control.isChecked());
}

async function resetPreferences(page) {
    const reset = dialog(page).getByTestId('reset-preferences');
    await savePreference(page, () => reset.click());
    assert.equal(await size(page).inputValue(), '100');
    for (const key of switches)
        assert.equal(await checkbox(page, key).isChecked(), false);
    await closePopup(page, 'accessibility');
}

export async function checkGuestDefaults(page, locale = 'en') {
    await themeMenu(page, locale, 'system');
    await closePopup(page, 'theme-switcher');
    await openPreferences(page);
    assert.equal(await size(page).inputValue(), '100');
    for (const key of switches)
        assert.equal(await checkbox(page, key).isChecked(), false);
    await closePopup(page, 'accessibility');
}

export async function setMemberPreferences(page, locale) {
    await setTheme(page, locale, 'system', 'dark');
    await openPreferences(page);
    await toggle(page, 'contrast');
    await closePopup(page, 'accessibility');
}

export async function verifyMemberPreferences(page, locale) {
    await resolved(page, true);
    await page.locator('html[data-contrast=true]').waitFor();
    await openPreferences(page);
    assert.ok(await checkbox(page, 'contrast').isChecked());
    await resetPreferences(page);
    await themeMenu(page, locale, 'system');
    await closePopup(page, 'theme-switcher');
}

async function invalidPreferences(page, request) {
    const headers = request.headers();
    const response = await page.context().request.patch('/preferences', {
        headers: {
            accept: 'application/json',
            'x-preference-scope': headers['x-preference-scope'],
            'x-xsrf-token': headers['x-xsrf-token'],
        },
        data: { textSize: 201, contrast: 'yes' },
    });
    assert.equal(response.status(), 422);
}

async function checkThemes(page, locale) {
    await page.emulateMedia({ colorScheme: 'dark' });
    await resolved(page, true);
    const saved = await setTheme(page, locale, 'system', 'light');
    await resolved(page, false);
    await page.emulateMedia({ colorScheme: 'light' });
    await page.emulateMedia({ colorScheme: 'dark' });
    await resolved(page, false);
    await setTheme(page, locale, 'light', 'dark');
    await page.emulateMedia({ colorScheme: 'light' });
    await resolved(page, true);
    await page.reload();
    await currentLanguage(page, locale);
    await resolved(page, true);
    await setTheme(page, locale, 'dark', 'system');
    await resolved(page, false);
    if (locale === 'en') await invalidPreferences(page, saved);
}

async function checkKeyboard(page, locale) {
    const skip = page.getByRole('link', {
        name: copy[locale].common.skip,
        exact: true,
    });
    await page.keyboard.press('Tab');
    assert.ok(await skip.evaluate((link) => link === document.activeElement));
    await page.keyboard.press('Enter');
    await page.locator('main:focus').waitFor();
    const register = page
        .getByRole('main')
        .locator('a.site-action[href$="/register"]');
    await tabTo(page, register);
    await page.keyboard.press('Enter');
    await page.waitForURL('/register');
    await page.locator('main:focus, main h1:focus').waitFor();
    await page.waitForFunction(
        (name) => document.title.includes(name),
        copy[locale].access.join,
    );
    await page.goBack();
    await page.locator('main a.site-action[href$="/register"]').waitFor();
    await page.locator('main:focus, main :focus').first().waitFor();
}

async function checkDisplay(page, locale, dir) {
    await page.goto('/register');
    await currentLanguage(page, locale);
    await openPreferences(page);
    const modal = dialog(page);
    const tabStops = await modal
        .locator('input:enabled, select:enabled, button:enabled')
        .count();
    for (let i = 0; i <= tabStops; i++) {
        await page.keyboard.press('Tab');
        assert.ok(
            await modal.evaluate((el) => el.contains(document.activeElement)),
        );
    }
    await page.keyboard.press('Shift+Tab');
    assert.ok(
        await modal.evaluate((el) => el.contains(document.activeElement)),
    );
    assert.equal(await calendar(page).inputValue(), 'gregorian');
    await savePreference(page, () => calendar(page).press('End'), {
        calendar: 'ethiopian',
    });
    for (const key of switches) await toggle(page, key);
    await size(page).focus();
    await savePreference(page, () => page.keyboard.press('End'), {
        textSize: 200,
    });
    await page
        .locator(
            'html[data-text-size="200"][data-contrast=true][data-reduced-motion=true]',
        )
        .waitFor();
    await checkReflow(page, locale, 'enlarged dialog');
    await checkTree(page, locale, 'display-preferences');
    await closePopup(page, 'accessibility');
    await page.reload();
    await currentLanguage(page, locale);
    await page
        .locator('html[data-text-size="200"][data-contrast=true]')
        .waitFor();
    assert.equal(
        await page.evaluate(
            () => getComputedStyle(document.documentElement).fontSize,
        ),
        '32px',
    );
    await checkReflow(page, locale, 'enlarged registration');
    await openPreferences(page);
    for (const key of switches)
        assert.ok(await checkbox(page, key).isChecked());
    assert.equal(await size(page).inputValue(), '200');
    assert.equal(await calendar(page).inputValue(), 'ethiopian');
    await page.screenshot({
        path: join(dir, locale + '-accessibility-320.png'),
        animations: 'disabled',
        mask: [page.locator('main input')],
    });
    await resetPreferences(page);
    await page.reload();
    await currentLanguage(page, locale);
    await page.locator('html[data-calendar=ethiopian]').waitFor();
    await checkGuestDefaults(page, locale);
    await page.emulateMedia({
        forcedColors: 'active',
        reducedMotion: 'reduce',
    });
    const first = page.locator('#name');
    await first.focus();
    await page.keyboard.press('Tab');
    const next = page.locator('main input:focus');
    await next.waitFor();
    assert.ok(
        await next.evaluate((input) => {
            const style = getComputedStyle(input);
            return (
                parseFloat(style.outlineWidth) >= 1 &&
                style.outlineStyle !== 'none'
            );
        }),
        'Forced colours must preserve keyboard focus',
    );
    await checkReflow(page, locale, 'forced colours');
}

export async function checkAccessibility({ browser, base, dir }) {
    for (const locale of Object.keys(languages)) {
        console.log('Checking guest accessibility', locale);
        const context = await browser.newContext({
            baseURL: base,
            locale: 'en-US',
            viewport: { width: 320, height: 812 },
            colorScheme: 'light',
        });
        const errors = [];
        const page = await context.newPage();
        page.setDefaultTimeout(10000);
        page.on('pageerror', (error) => errors.push(error.name));
        page.on('console', (msg) => {
            if (['error', 'warning'].includes(msg.type()))
                errors.push(msg.type());
        });
        try {
            await page.goto('/');
            await currentLanguage(page, 'en');
            if (locale !== 'en') {
                await selectLanguage(page, locale);
                await page.reload();
                await currentLanguage(page, locale);
            }
            await checkKeyboard(page, locale);
            await checkThemes(page, locale);
            await checkDisplay(page, locale, dir);
            if (locale === 'en') await checkConcurrentChanges(context);
            assert.deepEqual(errors, []);
        } finally {
            await context.close();
        }
    }
    const times = changeTimes.toSorted((a, b) => a - b);
    console.log('Keyboard theme selection through save and focus return', {
        samples: times.length,
        medianMs: times[Math.floor(times.length / 2)],
        p95Ms: times[Math.ceil(times.length * 0.95) - 1],
    });
}

async function checkConcurrentChanges(context) {
    const first = await context.newPage();
    const second = await context.newPage();
    for (const page of [first, second]) {
        await page.goto('/register');
        await page.getByTestId('theme-switcher').first().waitFor();
    }
    async function choose(page, mode) {
        await page.getByTestId('theme-switcher').first().click();
        await page.locator('[data-theme=' + mode + ']').click();
    }
    // Hold the first response after the server has written it.
    const saved = Promise.withResolvers();
    const release = Promise.withResolvers();
    await first.route('**/preferences', async (route) => {
        const response = await route.fetch();
        saved.resolve();
        await release.promise;
        await route.fulfill({ response });
    });
    await choose(first, 'dark');
    await saved.promise;
    const last = second.waitForResponse('**/preferences');
    await choose(second, 'light');
    release.resolve();
    assert.equal((await last).status(), 200);
    for (const page of [first, second]) {
        await page.locator('html[data-appearance=light]').waitFor();
    }
    await first.reload();
    await first.locator('html[data-appearance=light]').waitFor();
    await first.unroute('**/preferences');
    await first.route('**/preferences', (route) =>
        route.fulfill({ status: 503, body: '{}' }),
    );
    await choose(first, 'dark');
    await first
        .getByRole('alert')
        .filter({ hasText: copy.en.common.preferencesError })
        .waitFor();
    await first.locator('html[data-appearance=light]').waitFor();
}
