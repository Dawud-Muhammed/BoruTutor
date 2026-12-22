import assert from 'node:assert/strict';
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { setTimeout as pause } from 'node:timers/promises';
import { savePreference } from './accessibility.mjs';
import {
    enter,
    field,
    find,
    item,
    open,
    price,
    ready,
} from './agreement-stale.mjs';

async function exercise(page, url, inspect, dir, narrow) {
    const zero = performance.now();
    const markers = {};
    async function observe(name) {
        markers[name] = Math.round(performance.now() - zero);
        await inspect(page, 'repeat-' + name);
        if (dir) await pause(1450);
    }
    await open(page, url);
    const calendar = field(page.locator('main'), 'calendar');
    const original = await calendar.inputValue();
    async function switchTo(value) {
        if ((await calendar.inputValue()) !== value)
            await savePreference(page, () => calendar.selectOption(value), {
                calendar: value,
            });
    }
    await switchTo('gregorian');
    await enter(page, 'agreement-edit');
    assert.equal(await field(page, 'unit').inputValue(), 'month');
    assert.equal(await field(page, 'frequency').count(), 0);
    await enter(page, 'plan-repeat');
    assert.equal(
        await item(page, 'plan-day-1').getAttribute('aria-pressed'),
        'false',
    );
    // Keep this journey runnable once the illustrative February is in the past.
    // PHP unit cases always exercise the original February 2027 dates.
    let year = 2027;
    while (
        Date.UTC(year, 1, 1) <= Date.now() ||
        new Date(Date.UTC(year, 1, 1)).getUTCDay() !== 1 ||
        new Date(Date.UTC(year, 2, 0)).getUTCDate() !== 28
    )
        year++;
    const month = year + '-02-';
    const dates = ['01', '03', '08', '10', '15', '17', '22', '24'].map(
        (day) => month + day,
    );
    await field(page, 'plan-year').fill(String(year));
    await field(page, 'plan-month').selectOption('2');
    await field(page, 'pattern.from').fill('16:00');
    await field(page, 'pattern.to').fill('18:00');
    await enter(page, 'plan-day-1');
    const toggle = 'plan-date-' + month + '10';
    async function recalculate(button, skip) {
        const [response] = await Promise.all([
            page.waitForResponse((r) => {
                if (!r.url().endsWith(url + '/preview')) return false;
                const pattern = r.request().postDataJSON().pattern;
                return (
                    pattern.days.length === 2 &&
                    pattern.exclude.length === Number(skip)
                );
            }),
            enter(page, button),
        ]);
        assert.equal(response.status(), 200);
        const sent = response.request().postDataJSON();
        for (const field of [
            'frequency',
            'lessons',
            'total',
            'minutes',
            'allocations',
        ])
            assert.ok(!(field in sent));
        const { terms, quote, available } = await response.json();
        assert.equal(available, true);
        const expected = dates.filter((date) => !skip || date !== month + '10');
        assert.deepEqual(
            terms.lessons.map((row) => row.date),
            expected,
        );
        assert.ok(
            terms.lessons.every(
                (row) => row.minutes === 120 && row.time === '16:00',
            ),
        );
        assert.equal(terms.frequency, 2);
        assert.equal(quote.total, 80000);
        assert.deepEqual(
            quote.allocations,
            skip
                ? [11429, 11429, 11429, 11429, 11428, 11428, 11428]
                : Array(8).fill(10000),
        );
        await page
            .locator(
                '[data-test=plan-count][data-count="' + expected.length + '"]',
            )
            .waitFor();
        assert.equal(
            await item(page, toggle).getAttribute('aria-pressed'),
            String(!skip),
        );
        await price(page, 80000, 4000, 76000);
        if (narrow) await item(page, 'plan-count').scrollIntoViewIfNeeded();
        else
            await item(page, 'agreement-editor').evaluate((el) =>
                el.scrollIntoView(),
            );
    }
    await recalculate('plan-day-3', false);
    await observe('eight');
    await recalculate(toggle, true);
    await observe('seven');
    await recalculate(toggle, false);
    await observe('restored');
    await switchTo('ethiopian');
    assert.equal(await item(page, toggle).getAttribute('aria-pressed'), 'true');
    assert.equal(
        await item(page, 'plan-count').getAttribute('data-count'),
        '8',
    );
    await switchTo('gregorian');
    await enter(page, 'agreement-preview');
    await item(page, 'agreement-submit').waitFor();
    await observe('review');
    await enter(page, 'plan-details');
    const rows = item(page, 'agreement-lesson');
    await rows.first().waitFor();
    assert.deepEqual(
        await rows
            .locator('time:first-of-type')
            .evaluateAll((list) =>
                list
                    .map((el) => el.dateTime)
                    .filter((date) => date.length === 10),
            ),
        dates,
    );
    assert.equal(await rows.locator('[data-santim="10000"]').count(), 8);
    await enter(page, 'agreement-submit');
    await item(page, 'agreement-editor').waitFor({ state: 'detached' });
    await ready(page);
    await price(page, 80000, 4000, 76000);
    assert.equal(
        await item(page, 'agreement').getAttribute('data-status'),
        'awaiting',
    );
    assert.equal(
        await item(page, 'plan-count').getAttribute('data-count'),
        '8',
    );
    // Keep the actual server response in the capture after the route change.
    if (dir) await observe('submitted');
    await switchTo(original);
    if (dir)
        writeFileSync(
            join(dir, 'agreement-pattern.json'),
            JSON.stringify({ year, markers }) + '\n',
            { mode: 0o600 },
        );
}

export async function monthly({ hana, inspect, narrow }, browser, errors, dir) {
    const url = await find(hana, 'Monthly mathematics');
    if (!dir) return exercise(hana, url, inspect, dir, narrow);
    // Only capture the authenticated fictional agreement flow. Session
    // storage stays in memory and password entry is outside the recording.
    const viewport = narrow
        ? hana.viewportSize()
        : { width: 1536, height: 1080 };
    const context = await browser.newContext({
        viewport,
        baseURL: process.env.APP_URL,
        storageState: await hana.context().storageState(),
        hasTouch: narrow,
        recordVideo: { dir, size: viewport },
    });
    const page = await context.newPage();
    page.setDefaultTimeout(14000);
    page.on('pageerror', (error) => errors.push(error.name));
    page.on('response', (r) => {
        if (r.status() >= 500) errors.push(r.status());
    });
    await page.route('**/*', (route) =>
        new URL(route.request().url()).origin === process.env.APP_URL
            ? route.continue()
            : route.abort(),
    );
    try {
        await exercise(page, url, inspect, dir, narrow);
    } finally {
        const video = page.video();
        await context.close();
        await video.saveAs(join(dir, 'agreement-pattern.webm'));
        await video.delete();
    }
}
