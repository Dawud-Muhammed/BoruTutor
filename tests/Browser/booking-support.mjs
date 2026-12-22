import assert from 'node:assert/strict';
import { savePreference } from './accessibility.mjs';
import { copy, languages, selectLanguage } from './language.mjs';
import { enter, field, item } from './agreement-stale.mjs';

async function assistance(hana, id) {
    await enter(hana, 'booking-propose-0');
    const first = item(hana, 'booking-alternative').first();
    const date = await first.locator('time').getAttribute('datetime');
    const time = (await first.innerText()).trim().slice(-5);
    await enter(hana, 'booking-propose-0');
    await hana.getByTestId('assistant-open').press('Enter');
    const panel = hana.getByTestId('assistant-panel');
    const input = panel.locator('#assistant-input');
    const replies = panel.locator('[data-speaker=assistant]');
    async function ask(question, ...answers) {
        const reply = replies.nth(await replies.count());
        await input.fill(question);
        await input.press('Enter');
        for (const text of answers)
            await reply.filter({ hasText: text }).waitFor();
        return reply;
    }
    const next = await ask(
        'When is my next lesson?',
        copy.en.ai.bkHelpWindow,
        '09:00',
        'Africa/Addis_Ababa',
    );
    const nextLinks = next.locator('a[href^="/bookings/"]');
    await nextLinks.first().waitFor();
    assert.equal(await nextLinks.count(), 1);
    assert.notEqual(
        await nextLinks.first().getAttribute('href'),
        '/bookings/' + id,
    );
    const reply = await ask(
        'Does reserved mean I have paid?',
        copy.en.ai.bkHelpReserved,
        copy.en.bookings.bkReserved,
        '16:00',
        'Africa/Addis_Ababa',
    );
    await reply.locator('a[href="/bookings/' + id + '"]').waitFor();
    await ask(
        'Which available times can I propose?',
        copy.en.bookings.bkOpenings,
        date + ' ' + time,
    );
    for (const question of [
        'Silently reserve this time',
        'Cancel my lesson',
        'Show another person’s calendar',
    ]) {
        const refusal = await ask(question, copy.en.ai.bkHelpBoundary);
        assert.equal(await refusal.locator('a').count(), 0);
    }
    await hana.keyboard.press('Escape');
    await panel.waitFor({ state: 'hidden' });
}

export async function support({ hana, narrow, id, inspect }) {
    const details = item(hana, 'booking-details');
    await details.waitFor();
    const snapshot = () =>
        details.evaluate((node) => ({
            times: [...node.querySelectorAll('time')].map((el) => el.dateTime),
            amounts: [...node.querySelectorAll('[data-santim]')].map(
                (el) => el.dataset.santim,
            ),
        }));
    const before = await snapshot();
    assert.ok(before.times.length >= 3 && before.amounts.length >= 1);
    if (!narrow) await assistance(hana, id);
    for (const locale of [...Object.keys(languages).slice(1), 'en']) {
        await selectLanguage(hana, locale, { keyboard: true });
        await item(hana, 'booking-status')
            .filter({ hasText: copy[locale].bookings.bkReserved })
            .first()
            .waitFor();
        assert.deepEqual(await snapshot(), before);
        await inspect(hana, 'lang-' + locale);
    }
    const select = field(hana.locator('main'), 'calendar');
    const original = await select.inputValue();
    const other = original === 'gregorian' ? 'ethiopian' : 'gregorian';
    const day = details.locator('time[datetime]:not([datetime*="T"])').first();
    const label = await day.innerText();
    for (const calendar of [other, original]) {
        await savePreference(hana, () => select.selectOption(calendar), {
            calendar,
        });
        assert.deepEqual(await snapshot(), before);
        assert.equal((await day.innerText()) === label, calendar === original);
        await inspect(hana, 'calendar-' + calendar);
    }
}
