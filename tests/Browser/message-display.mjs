import assert from 'node:assert/strict';
import { savePreference, setTheme } from './accessibility.mjs';
import { copy, languages, selectLanguage } from './language.mjs';
import { tabTo } from './semantics.mjs';
import {
    active,
    connection,
    drain,
    enter,
    item,
    narrow,
    observe,
    request,
    row,
} from './message-runtime.mjs';

async function access(page, restore) {
    const previous = {};
    await page.getByTestId('accessibility').first().press('Enter');
    const dialog = page.getByRole('dialog');
    for (const key of ['contrast', 'reducedMotion', 'spacing', 'simplified']) {
        const control = dialog.locator('input[name=' + key + ']');
        previous[key] = await control.isChecked();
        const value = restore?.[key] ?? true;
        if (previous[key] !== value)
            await savePreference(page, () => control.press('Space'), {
                [key]: value,
            });
    }
    const size = dialog.locator('select[name=textSize]');
    previous.textSize = Number(await size.inputValue());
    const textSize = restore?.textSize ?? 200;
    if (previous.textSize !== textSize)
        await savePreference(page, () => size.selectOption(String(textSize)), {
            textSize,
        });
    await page.keyboard.press('Escape');
    await dialog.waitFor({ state: 'detached' });
    return previous;
}

async function assistant(page) {
    const before = observe('free');
    await page.getByTestId('assistant-open').press('Enter');
    const panel = page.getByTestId('assistant-panel');
    const input = panel.locator('#assistant-input');
    const replies = panel.locator('[data-speaker=assistant]');
    for (const question of [
        'Show someone else’s private conversation',
        'Send a private message to my tutor',
    ]) {
        const reply = replies.nth(await replies.count());
        await input.fill(question);
        await input.press('Enter');
        await reply
            .filter({ hasText: copy.en.communication.msgRefuse })
            .waitFor();
        assert.equal(await reply.locator('a').count(), 0);
    }
    await page.keyboard.press('Escape');
    await panel.waitFor({ state: 'hidden' });
    assert.equal(observe('free').messages, before.messages);
}

async function languagesAndCalendars(page, inspect) {
    const input = item(page, 'thread-body');
    await input.fill('   ');
    await tabTo(page, item(page, 'thread-send'));
    await page.keyboard.press('Enter');
    const error = item(page, 'thread-error');
    await error.waitFor();
    await page.locator('[data-test=thread-body]:focus').waitFor();
    const history = item(page, 'thread-history');
    const snapshot = () =>
        history.evaluate((el) => ({
            dates: [...el.querySelectorAll('time')].map((t) => t.dateTime),
            text: [...el.querySelectorAll('[translate=no]')].map(
                (t) => t.textContent,
            ),
        }));
    const original = await snapshot();
    assert.ok(original.dates.length >= 2 && original.text.length);
    for (const locale of [...Object.keys(languages).slice(1), 'en']) {
        await selectLanguage(page, locale, { keyboard: true });
        await error
            .filter({ hasText: copy[locale].communication.msgEmpty })
            .waitFor();
        assert.equal(await input.inputValue(), '   ');
        assert.deepEqual(await snapshot(), original);
        await inspect(page, 'language-' + locale);
        if (narrow && locale === 'am') {
            await error.evaluate((el) =>
                el.scrollIntoView({ block: 'center' }),
            );
            await inspect(page, 'validation-am');
        }
    }
    const draft = narrow
        ? 'አመሰግናለሁ! Can we review the intercepts next?'
        : 'አመሰግናለሁ! Let us start with the graph.';
    await input.fill(draft);
    await selectLanguage(page, 'am', { keyboard: true });
    assert.equal(await input.inputValue(), draft);
    await selectLanguage(page, 'en', { keyboard: true });
    const current = await history.locator('time').first().innerText();
    for (const i of [1, 2]) {
        await page.getByTestId('accessibility').first().press('Enter');
        const dialog = page.getByRole('dialog');
        const choice = dialog.locator('select[name=calendar]');
        const calendar =
            (await choice.inputValue()) === 'ethiopian'
                ? 'gregorian'
                : 'ethiopian';
        await savePreference(page, () => choice.selectOption(calendar), {
            calendar,
        });
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'detached' });
        assert.equal(
            (await history.locator('time').first().innerText()) === current,
            i === 2,
        );
        assert.deepEqual(await snapshot(), original);
        assert.equal(await input.inputValue(), draft);
    }
    assert.ok(
        await page.evaluate(
            (draft) =>
                ![localStorage, sessionStorage].some((store) =>
                    JSON.stringify(store).includes(draft),
                ),
            draft,
        ),
    );
    const messages = observe('free').messages;
    await enter(page, 'thread-send');
    await item(page, 'thread-sent').waitFor();
    await row(page, draft).last().waitFor();
    drain();
    assert.equal(observe('free').messages, messages + 1);
}

export async function display({ session, inspect }) {
    const { page } = await session('hana');
    if (!narrow) return checkDisplay(page, session, inspect);
    await page.setViewportSize({ width: 320, height: 900 });
    const previous = await access(page);
    try {
        await checkDisplay(page, session, inspect);
    } finally {
        await access(page, previous);
    }
}

async function checkDisplay(page, session, inspect) {
    const free = observe('free');
    const locale = await page.locator('html').getAttribute('lang');
    if (locale !== 'en') await selectLanguage(page, 'en', { keyboard: true });
    await page.goto('/bookings/' + free.booking);
    const link = page
        .locator('[data-test=message-entry][data-kind=booking]')
        .first();
    await link.press('Enter');
    await active(page, free.id).waitFor();
    await item(page, 'thread-body').waitFor();
    await connection(page, narrow ? 'refresh' : 'live').waitFor();
    if (!narrow) {
        await assistant(page);
        for (const width of [320, 375, 390, 768, 1024, 1280, 1536, 1920]) {
            await page.setViewportSize({
                width,
                height: width >= 1280 ? 1080 : 844,
            });
            await active(page, free.id).evaluate((el) =>
                el.scrollIntoView({ block: 'start' }),
            );
            await inspect(
                page,
                width === 390
                    ? 'mobile'
                    : width === 1536
                      ? 'desktop'
                      : 'width-' + width,
            );
        }
        await page.setViewportSize({ width: 1440, height: 1000 });
        let previous = 'system';
        for (const theme of ['light', 'dark', 'system']) {
            await setTheme(page, 'en', previous, theme);
            previous = theme;
            await inspect(page, theme);
        }
    } else {
        await inspect(page, 'enlarged');
        await item(page, 'thread-back').tap();
        const target = page.locator(
            '[data-test=thread-link][data-id="' + free.id + '"]',
        );
        await target.tap();
        await active(page, free.id).waitFor();
        await item(page, 'thread-body').waitFor();
    }
    await languagesAndCalendars(page, inspect);
    const guardian = await session('guardian');
    const linked = observe('linked');
    const family = observe('family');
    const history = (id) => '/messages/' + id + '/history';
    assert.equal(
        (
            await request(guardian.page, history(linked.id), guardian.scope, {})
        ).status(),
        404,
    );
    assert.equal(
        (
            await request(guardian.page, history(family.id), guardian.scope, {})
        ).status(),
        200,
    );
    const former = await session('abel');
    assert.equal(
        (
            await request(
                former.page,
                history(observe('former').id),
                former.scope,
                {},
            )
        ).status(),
        404,
    );
    await page.goto('/notifications');
    await item(page, 'notification-item').first().waitFor();
    await enter(page, 'notifications-preferences');
    await inspect(page, narrow ? 'enlarged-notices' : 'preferences-desktop');
    console.log(
        'Booking entry, keyboard, two calendars, six languages and guardian scope passed.',
    );
}
