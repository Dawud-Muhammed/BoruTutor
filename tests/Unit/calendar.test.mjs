import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    adjacentMonth,
    calendarInZone,
    convertDate,
} from '../../resources/js/lib/calendar.ts';

const local = calendarInZone('Africa/Addis_Ababa');
const et = (year, month, day) => ({ calendar: 'ethiopian', year, month, day });
const greg = (year, month, day) => ({
    calendar: 'gregorian',
    year,
    month,
    day,
});

await test('reported Ethiopian New Year dates and both Pagumen endings', () => {
    // https://www.ena.et/web/eng/w/eng_3328038 and https://www.ena.et/web/ara/w/ara_5140840
    for (const [date, ethiopian] of [
        ['2023-09-11', et(2015, 13, 6)],
        ['2023-09-12', et(2016, 1, 1)],
        ['2024-09-10', et(2016, 13, 5)],
        ['2024-09-11', et(2017, 1, 1)],
    ]) {
        assert.deepEqual(local(date).ethiopian, ethiopian);
        const converted = convertDate(ethiopian);
        assert.equal(converted.iso, date);
        assert.deepEqual(converted.entered, ethiopian);
    }
});

await test('all days from 1800 to 2199 agree with ICU and round-trip, including century changes', () => {
    const oracle = new Intl.DateTimeFormat('en-GB', {
        calendar: 'ethiopic',
        numberingSystem: 'latn',
        timeZone: 'UTC',
        year: 'numeric',
        month: 'numeric',
        day: 'numeric',
    });
    assert.equal(oracle.resolvedOptions().calendar, 'ethiopic');
    for (
        let ms = Date.UTC(1800, 0, 1);
        ms < Date.UTC(2200, 0, 1);
        ms += 86_400_000
    ) {
        const date = new Date(ms).toISOString().slice(0, 10);
        const parts = oracle.formatToParts(ms);
        const read = (key) => Number(parts.find((p) => p.type === key).value);
        const expected = et(read('year'), read('month'), read('day'));
        assert.deepEqual(local(date).ethiopian, expected, date);
        assert.equal(convertDate(expected).iso, date);
    }
});

await test('leap dates are validated without rollover', () => {
    assert.deepEqual(local('2024-02-29').ethiopian, et(2016, 6, 21));
    assert.deepEqual(local('2000-02-29').ethiopian, et(1992, 6, 21));
    for (const invalid of [
        '1900-02-29',
        '2100-02-29',
        '2024-02-30',
        '2023-04-31',
        '2023-00-01',
        '2023-13-01',
        '2023-02-00',
        '2023-09-12T12:00:00',
    ])
        assert.equal(local(invalid), null, invalid);
    for (const invalid of [
        et(2016, 13, 6),
        et(2015, 13, 7),
        et(2015, 1, 31),
        et(2016, 0, 1),
        et(2016, 14, 1),
        et(2016, 1, 0),
        et(0, 1, 1),
        et(2016, 2.5, 1),
        et(NaN, 1, 1),
        et(2016, 1, 1.25),
        greg(2023, 2, 29),
        { ...greg(2024, 1, 1), calendar: 'unknown' },
    ])
        assert.equal(convertDate(invalid), null);
});

await test('adjacent months include the thirteenth and cross year boundaries', () => {
    assert.deepEqual(adjacentMonth(et(2016, 1, 1), -1), et(2015, 13, 1));
    assert.deepEqual(adjacentMonth(et(2015, 12, 30), 1), et(2015, 13, 6));
    assert.deepEqual(adjacentMonth(et(2016, 12, 30), 1), et(2016, 13, 5));
    assert.deepEqual(adjacentMonth(et(2016, 13, 5), 1), et(2017, 1, 5));
    assert.deepEqual(adjacentMonth(greg(2024, 1, 31), 1), greg(2024, 2, 29));
    assert.deepEqual(adjacentMonth(greg(2024, 1, 1), -1), greg(2023, 12, 1));
    assert.equal(adjacentMonth(et(2016, 13, 6), 1), null);
});

await test('the display zone changes a local day, never a date-only value or instant', () => {
    const other = calendarInZone('America/Los_Angeles');
    const date = '2023-09-12';
    assert.deepEqual(local(date), other(date));
    const instant = new Date('2023-09-11T21:00:00Z');
    assert.deepEqual(local(instant).ethiopian, et(2016, 1, 1));
    assert.deepEqual(other(instant).ethiopian, et(2015, 13, 6));
    assert.deepEqual(local('2023-09-12T00:00:00+03:00'), local(instant));
    assert.deepEqual(local('2023-09-11T20:59:59Z').ethiopian, et(2015, 13, 6));
    assert.equal(instant.toISOString(), '2023-09-11T21:00:00.000Z');
});
