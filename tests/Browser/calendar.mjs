import assert from 'node:assert/strict';
import { savePreference } from './accessibility.mjs';
import {
    copy,
    currentLanguage,
    languages,
    selectLanguage,
} from './language.mjs';
import { checkReflow, inspectLocalized } from './layout.mjs';

async function enter(field, number) {
    await field.focus();
    await field.press('ControlOrMeta+a');
    await field.pressSequentially(String(number));
}

export async function calendars(page) {
    const viewport = page.viewportSize();
    const dark = await page.evaluate(
        () => matchMedia('(prefers-color-scheme: dark)').matches,
    );
    await page.goto('/settings/appearance');
    await currentLanguage(page, 'en');
    const chooser = page.locator('main select[name=calendar]');
    const year = page.locator('#calendar-year');
    const month = page.locator('#calendar-month');
    const day = page.locator('#calendar-day');
    const equivalent = page.getByTestId('equivalent-date').locator('time');
    const error = page.locator('#calendar-error');

    assert.equal(await chooser.inputValue(), 'gregorian');
    await savePreference(page, () => chooser.press('End'), {
        calendar: 'ethiopian',
    });
    await enter(year, 2015);
    await year.press('Tab');
    await page.locator('#calendar-month:focus').waitFor();
    await page.keyboard.press('End');
    await page.keyboard.press('Tab');
    await page.locator('#calendar-day:focus').waitFor();
    await enter(day, 6);
    assert.equal(await month.inputValue(), '13');
    assert.equal(await equivalent.getAttribute('datetime'), '2023-09-11');
    assert.equal(await equivalent.textContent(), '11 September 2023');

    await page
        .getByRole('button', {
            name: copy.en.calendar.calendarNext,
            exact: true,
        })
        .press('Enter');
    assert.equal(await year.inputValue(), '2016');
    assert.equal(await month.inputValue(), '1');
    await month.press('End');
    assert.equal(await day.getAttribute('aria-invalid'), 'true');
    assert.equal(await day.getAttribute('aria-describedby'), 'calendar-error');
    await error.locator('a').press('Enter');
    await page.locator('#calendar-day:focus').waitFor();

    for (const code of Object.keys(languages)) {
        if (code !== 'en') await selectLanguage(page, code, { keyboard: true });
        const catalog = copy[code].calendar;
        assert.equal(await chooser.inputValue(), 'ethiopian');
        assert.equal(await year.inputValue(), '2016');
        assert.equal(await month.inputValue(), '13');
        assert.equal(await day.inputValue(), '6');
        assert.equal(
            await error.innerText(),
            catalog.calendarDayError.replace(':last', '5'),
        );
        assert.deepEqual(
            await month.locator('option').allTextContents(),
            Array.from(
                { length: 13 },
                (_, i) => catalog['ethiopianMonth' + (i + 1)],
            ),
        );
        await checkReflow(page, code, 'calendar error');
        await day.press('ArrowDown');
        assert.equal(await equivalent.getAttribute('datetime'), '2024-09-10');
        assert.equal(
            await equivalent.textContent(),
            '10 ' + catalog.gregorianMonth9 + ' 2024',
        );
        await inspectLocalized(page, code, 'calendar');
        if (code !== 'aa') await enter(day, 6);
    }

    await page.reload();
    await currentLanguage(page, 'aa');
    assert.equal(await chooser.inputValue(), 'ethiopian');
    await page.setViewportSize({ width: 320, height: 812 });
    const controls = page.locator('main');
    await savePreference(page, () =>
        controls.locator('select[name=textSize]').selectOption('200'),
    );
    for (const name of ['spacing', 'contrast', 'reducedMotion']) {
        await savePreference(page, () =>
            controls.locator('input[name=' + name + ']').check(),
        );
    }
    await chooser.focus();
    await checkReflow(page, 'aa', 'enlarged calendar');
    assert.ok(
        await chooser.evaluate(
            (node) =>
                getComputedStyle(node.parentElement).outlineStyle !== 'none',
        ),
    );
    await savePreference(page, () =>
        controls.getByTestId('reset-preferences').click(),
    );
    assert.equal(await chooser.inputValue(), 'ethiopian');
    await selectLanguage(page, 'en', { keyboard: true });
    await enter(year, 2017);
    await month.press('Home');
    await enter(day, 1);
    assert.equal(await equivalent.getAttribute('datetime'), '2024-09-11');
    await savePreference(page, () => chooser.press('Home'), {
        calendar: 'gregorian',
    });
    assert.equal(await month.locator('option').count(), 12);
    assert.equal(await year.inputValue(), '2024');
    assert.equal(await month.inputValue(), '9');
    assert.equal(await day.inputValue(), '11');
    assert.equal(await equivalent.getAttribute('datetime'), '2024-09-11');
    assert.equal(await equivalent.textContent(), '1 Meskerem 2017');

    await page.reload();
    await currentLanguage(page, 'en');
    assert.equal(await chooser.inputValue(), 'gregorian');
    if (viewport) await page.setViewportSize(viewport);
    await page.emulateMedia({ colorScheme: dark ? 'dark' : 'light' });
    console.log(
        'Calendar keyboard controls, leap boundaries, errors and preference persistence passed in six languages',
    );
}
