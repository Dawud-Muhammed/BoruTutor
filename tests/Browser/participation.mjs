import assert from 'node:assert/strict';
import { mkdirSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { workspaceSession } from './accounts.mjs';
import { savePreference, setTheme } from './accessibility.mjs';
import { family } from './family.mjs';
import { groups } from './groups.mjs';
import { languages, selectLanguage, copy } from './language.mjs';
import { checkReflow } from './layout.mjs';
import { observation } from './observation.mjs';
import { checkTree } from './semantics.mjs';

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
const sessions = new Map();
const errors = [];
const narrow = process.env.AI_ASSISTANT_ENABLED === 'false';
const viewport = narrow
    ? { width: 320, height: 860 }
    : { width: 940, height: 720 };
let checks = 0;

async function preferences(page, enhance) {
    await page.getByTestId('accessibility').first().press('Enter');
    const modal = page.getByRole('dialog');
    await modal.waitFor();
    if (enhance) {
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
    }
    const calendar = modal.locator('select[name=calendar]');
    const next =
        (await calendar.inputValue()) === 'gregorian'
            ? 'ethiopian'
            : 'gregorian';
    await savePreference(page, () => calendar.selectOption(next), {
        calendar: next,
    });
    await page.keyboard.press('Escape');
    await modal.waitFor({ state: 'detached' });
}

async function session(key, path) {
    if (!sessions.has(key)) {
        const page = await workspaceSession(
            browser,
            errors,
            { member: accounts[key] },
            'member',
            narrow,
        );
        page.on('console', (msg) => {
            if (msg.type() === 'error') errors.push('console error');
        });
        page.on('requestfailed', (r) => {
            if (r.failure()?.errorText !== 'net::ERR_ABORTED')
                errors.push(r.resourceType());
        });
        page.on('request', (r) => {
            const url = new URL(r.url());
            if (
                url.origin === process.env.APP_URL &&
                url.pathname.startsWith('/translations/')
            )
                errors.push('private translation request');
        });
        if (narrow) {
            await page.emulateMedia({ reducedMotion: 'reduce' });
            await preferences(page, true);
            await page
                .locator(
                    'html[data-text-size="200"][data-contrast=true][data-reduced-motion=true]',
                )
                .waitFor();
        }
        sessions.set(key, page);
    }
    const page = sessions.get(key);
    await page.setViewportSize(viewport);
    const response = await page.goto(path);
    assert.equal(response.status(), 200);
    await page.locator('main h1').first().waitFor();
    return page;
}

async function post(page, path, data) {
    const token = (await page.context().cookies()).find(
        (cookie) => cookie.name === 'XSRF-TOKEN',
    );
    return page.request.post(path, {
        headers: {
            'X-XSRF-TOKEN': decodeURIComponent(token.value),
            Accept: 'application/json',
        },
        data,
        maxRedirects: 0,
    });
}

async function check(page) {
    const locale = await page.locator('html').getAttribute('lang');
    const path = new URL(page.url()).pathname;
    await checkTree(page, locale, path);
    await checkReflow(page, locale, path + ' @ ' + page.viewportSize().width);
    checks++;
}

async function capture(page, name, action) {
    await action?.();
    const directory = process.env.EVIDENCE_DIR;
    if (!directory || narrow) return;
    mkdirSync(directory, { recursive: true, mode: 0o700 });
    // Only capture the relevant panel. Other cards may include masked contact details.
    const panel = {
        'mixed-grade': page.getByRole('dialog'),
        'linked-learners': page.locator('#preparation'),
        'study-group-review': page.locator('[data-test="group-preview"]'),
        'study-group-workspace': page.locator('[data-test="group-roster"]'),
    }[name];
    if (panel)
        await panel.screenshot({
            path: join(directory, name + '.png'),
            animations: 'disabled',
        });
}

async function matrix() {
    const page = await session('guardian', '/family');
    let previous = 'system';
    let current = 'en';
    for (const [i, locale] of Object.keys(languages).entries()) {
        if (current !== locale)
            await selectLanguage(page, locale, { keyboard: true });
        current = locale;
        const theme = ['light', 'dark', 'system'][i % 3];
        await setTheme(page, locale, previous, theme);
        previous = theme;
        await preferences(page, false);
        for (const [path, group, key] of [
            ['/family', 'family', 'familyOverview'],
            ['/groups', 'groups', 'sgTitle'],
            ['/observation', 'observation', 'observationTitle'],
        ]) {
            await page.goto(path);
            await page.locator('main h1').first().waitFor();
            assert.equal(
                await page.locator('main h1').first().innerText(),
                copy[locale][group][key],
            );
            for (const width of [320, 375, 768, 1024, 1280, 1536]) {
                await page.setViewportSize({ width, height: 900 });
                await check(page);
            }
        }
        console.log(locale, theme, 'all six widths');
    }
    await selectLanguage(page, 'en', { keyboard: true });
}

try {
    const context = {
        session,
        check,
        post,
        narrow,
        capture,
        mobile: (key) => accounts[key].mobile,
    };
    for (const journey of [observation, family, groups, matrix]) {
        console.log('Starting', journey.name);
        await journey(context);
        console.log('Passed', journey.name);
    }
    assert.deepEqual(errors, []);
    console.log(
        checks,
        'accessibility and reflow checks, AI enabled:',
        !narrow,
    );
} finally {
    await browser.close();
}
