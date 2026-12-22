import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { workspaceSession } from './accounts.mjs';
import { savePreference, setTheme } from './accessibility.mjs';
import { checkContrast } from './contrast.mjs';
import { checkReflow } from './layout.mjs';
import { checkTree, tabTo } from './semantics.mjs';
import { enter, item, find, open } from './agreement-stale.mjs';
import { copy } from './language.mjs';
import { journeys } from './booking-journeys.mjs';
import { moves } from './booking-moves.mjs';
import { support } from './booking-support.mjs';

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
const narrow = process.env.AI_ASSISTANT_ENABLED === 'false';
const errors = [];
const dir = process.env.EVIDENCE_DIR;
if (dir) mkdirSync(dir, { recursive: true, mode: 0o700 });
const pages = new Map();
const counts = (title, operation = '') =>
    JSON.parse(
        execFileSync(
            'php',
            ['tests/Browser/booking-observer.php', title, operation],
            { encoding: 'utf8' },
        ),
    );
const booking = (title) => counts(title).id;
async function session(name) {
    if (pages.has(name)) return pages.get(name);
    const key = accounts[name]?.secret ? name : 'member';
    const page = await workspaceSession(
        browser,
        errors,
        { [key]: accounts[name] },
        key,
        narrow,
    );
    pages.set(name, page);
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

async function inspect(page, name = 'booking') {
    const lang = await page.locator('html').getAttribute('lang');
    await page.evaluate(() => document.fonts.ready);
    if (
        dir &&
        [
            'review',
            'mobile',
            'group',
            'comparison',
            'conflict',
            'desktop',
            'month',
            'month-next',
        ].includes(name)
    ) {
        await page.screenshot({
            path: join(dir, name + '.png'),
            animations: 'disabled',
        });
    }
    await checkReflow(page, lang, name);
    await checkTree(page, lang, name);
    await checkContrast(page, name);
    if (narrow)
        assert.equal(await page.getByTestId('assistant-open').count(), 0);
}

async function detail(page, id) {
    const response = page.waitForResponse('**/bookings/' + id + '/read');
    assert.equal((await page.goto('/bookings/' + id)).status(), 200);
    const row = await response;
    assert.equal(row.status(), 200);
    await item(page, 'booking-details').waitFor();
    return row.json();
}
async function review(page, title) {
    const url = await find(page, title);
    await open(page, url);
    await enter(page, 'agreement-reserve');
    await item(page, 'booking-preview').waitFor();
    assert.ok(await item(page, 'booking-unit-0').isChecked());
    return url.split('/').pop();
}

async function decision(page, action, expected = 200) {
    await enter(page, 'booking-' + action);
    const dialog = page.getByRole('dialog');
    await dialog.waitFor();
    if (action === 'cancel')
        await dialog
            .locator('[name=reason]')
            .fill('Another class needs this time.');
    const url = page.url();
    const response = page.waitForResponse(
        (r) => r.url() === url && r.request().method() === 'POST',
    );
    await tabTo(page, item(page, 'booking-confirm'));
    await page.keyboard.press('Enter');
    assert.equal((await response).status(), expected, action);
    if (action !== 'reserve' && expected === 200) {
        await item(page, 'booking-saved').waitFor();
        await item(page, 'booking-details').waitFor();
    }
}
async function reserve(page, conflict = false) {
    await decision(page, 'reserve', conflict ? 422 : 200);
    if (conflict) {
        await item(page, 'booking-conflict').waitFor();
        return null;
    }
    await item(page, 'booking-details').waitFor();
    return page.url().split('/').pop();
}

async function cancel(page, status = 'cancelled') {
    await decision(page, 'cancel');
    await page
        .locator('[data-test=booking-status][data-status=' + status + ']')
        .first()
        .waitFor();
}
async function individual(hana) {
    const title = 'Individual mathematics';
    const request = await review(hana, title);
    await hana.evaluate(() => window.scrollTo(0, 0));
    await inspect(hana, 'review');
    await hana.route(
        '**/bookings/reserve/' + request,
        async (route) => {
            assert.equal((await route.fetch()).status(), 200);
            await route.abort('failed');
        },
        { times: 1 },
    );
    await enter(hana, 'booking-reserve');
    await enter(hana, 'booking-confirm');
    await item(hana, 'booking-error').waitFor();
    assert.equal(counts(title).attempts, 1);
    const id = await reserve(hana);
    const row = await detail(hana, id);
    assert.equal(row.status, 'reserved');
    assert.equal(row.total, 60000);
    const lesson = row.sessions[0];
    assert.equal(
        Date.parse(lesson.endsAt) - Date.parse(lesson.startsAt),
        90 * 60000,
    );
    assert.equal(counts(title).attempts, 1);
    console.log(
        'A: individual reservation, 90 minutes, pending collection',
        'and U: lost response replay',
    );
    return id;
}

async function calendar(page, id) {
    await page.goto('/bookings');
    const card = page.locator(
        '[data-test=booking-list] [data-test=booking-session][data-id="' +
            id +
            '"]',
    );
    await card.waitFor();
    if (!narrow) {
        for (const width of [320, 375, 390, 430, 768, 1024, 1280, 1536, 1920]) {
            await page.setViewportSize({
                width,
                height: width >= 1280 ? 1080 : 844,
            });
            if (width === 390)
                await item(page, 'booking-list').evaluate((el) =>
                    el.scrollIntoView(),
                );
            await inspect(page, width === 390 ? 'mobile' : 'agenda-' + width);
        }
        await page.setViewportSize({ width: 1536, height: 1080 });
        await enter(page, 'booking-week');
        await page.locator('main button[aria-label=Next]').press('Enter');
        await card.waitFor();
        await item(page, 'booking-grid').waitFor();
        await page.evaluate(() => window.scrollTo(0, 0));
        await inspect(page, 'desktop');
        let previous = 'system';
        for (const theme of ['light', 'dark', 'system']) {
            await setTheme(page, 'en', previous, theme);
            previous = theme;
            await inspect(page, theme);
        }
        await item(page, 'booking-grid')
            .locator('div')
            .filter({ has: page.locator('[data-id="' + id + '"]') })
            .last()
            .getByRole('button')
            .first()
            .press('Enter');
        await item(page, 'booking-grid').waitFor({ state: 'detached' });
        await card.waitFor();
        await inspect(page, 'day');
        for (const view of ['month', 'agenda']) {
            await enter(page, 'booking-' + view);
            await item(
                page,
                view === 'month' ? 'booking-grid' : 'booking-list',
            ).waitFor();
            if (view === 'month') {
                const grid = item(page, 'booking-dates');
                const height = async () =>
                    Math.round((await grid.boundingBox()).height);
                const first = () =>
                    grid.locator('button').first().getAttribute('data-iso');
                const before = await first();
                const size = await height();
                await enter(page, 'booking-next');
                await page
                    .locator('[data-test=booking-grid][aria-busy=false]')
                    .waitFor();
                assert.notEqual(await first(), before);
                assert.equal(await height(), size);
                assert.ok(
                    await item(page, 'booking-next').evaluate(
                        (el) => el === document.activeElement,
                    ),
                );
                await inspect(page, 'month-next');
                await enter(page, 'booking-previous');
                await page
                    .locator('[data-test=booking-grid][aria-busy=false]')
                    .waitFor();
                assert.equal(await first(), before);
                assert.equal(await height(), size);
                assert.equal(
                    await grid.locator('button[aria-pressed=true]').count(),
                    1,
                );
            }
            await inspect(page, view);
        }
    }
    await card.press('Enter');
    await item(page, 'booking-details').waitFor();
    console.log('B, R: agenda navigation and calendar inspection');
}

async function deadline() {
    const page = await session('liya');
    const original = 'Deadline practice';
    const id = booking(original);
    const row = await detail(page, id);
    assert.equal(row.status, 'reserved');
    assert.ok(row.expiresAt);
    counts(original, 'expire');
    assert.equal((await detail(page, id)).status, 'expired');
    assert.equal(counts(original).claims, 0);
    const other = await session('abel');
    await review(other, 'Next in line');
    const winner = await reserve(other);
    assert.equal(counts(original, 'late').outcome, 'review');
    assert.equal(counts('Next in line').claims, 2);
    assert.equal((await detail(other, winner)).status, 'reserved');
    assert.equal((await detail(page, id)).status, 'expired');
    console.log(
        'M, N: controlled deadline and late credit left the new reservation protected',
    );
}

try {
    const hana = await session('hana');
    const tutor = await session('hybrid');
    const id = await individual(hana);
    await support({ hana, id, inspect, narrow });
    console.log(
        'S, T: six languages and both calendars, assistant ' +
            (narrow ? 'disabled' : 'local guidance and refusals'),
    );
    await calendar(tutor, id);
    await journeys({
        narrow,
        session,
        inspect,
        review,
        reserve,
        detail,
        cancel,
        booking,
        counts,
    });
    const ruth = await session('ruth');
    await moves({
        hana,
        tutor,
        ruth,
        booking,
        detail,
        inspect,
        review,
        reserve,
        decision,
        counts,
    });
    await deadline();
    await detail(hana, id);
    await cancel(hana);
    assert.equal(counts('Individual mathematics').claims, 0);
    const cancelled = await detail(hana, id);
    assert.equal(
        cancelled.cancellations[0].reason,
        'Another class needs this time.',
    );
    const notice = hana.locator('main [data-test=notification-item]').first();
    for (let attempt = 0; attempt < 10; attempt++) {
        await hana.goto('/notifications');
        await notice.waitFor();
        if (
            (await notice.innerText()).includes(
                copy.en.notifications.inboxBookingCancelled,
            )
        )
            break;
        await new Promise((resolve) => setTimeout(resolve, 300));
    }
    assert.ok(
        (await notice.innerText()).includes(
            copy.en.notifications.inboxBookingCancelled,
        ),
    );
    console.log(
        'O: unfunded cancellation retained the booking and released both claims',
    );
    assert.deepEqual(errors, []);
} finally {
    await browser.close();
}
