export const calendars = ['gregorian', 'ethiopian'] as const;
export type Calendar = (typeof calendars)[number];
export type CalendarDate = Readonly<{
    calendar: Calendar;
    year: number;
    month: number;
    day: number;
}>;

export function daysInMonth({
    calendar,
    year,
    month,
}: Omit<CalendarDate, 'day'>) {
    if (
        !Number.isInteger(year) ||
        year < 1 ||
        year > 9999 ||
        !Number.isInteger(month) ||
        month < 1
    )
        return 0;
    if (calendar === 'ethiopian') {
        if (month === 13) return year % 4 === 3 ? 6 : 5;
        return month <= 12 ? 30 : 0;
    }
    if (calendar !== 'gregorian' || month > 12) return 0;
    if (month !== 2) return [4, 6, 9, 11].includes(month) ? 30 : 31;
    return year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0) ? 29 : 28;
}

const dayMs = 86_400_000;
// Meskerem 1 in 2016 begins a 1,461-day Ethiopian cycle. Only the last year has six days in Pagumen.
const startYear = 2016;
const cycleStart = Date.UTC(2023, 8, 12);
const cycleDays = 1461;

function daysBeforeYear(year: number) {
    return Math.floor(((year - startYear) * cycleDays) / 4);
}

function toGregorian({ year, month, day }: CalendarDate): CalendarDate {
    const days = daysBeforeYear(year) + 30 * (month - 1) + day - 1;
    const date = new Date(cycleStart + days * dayMs);
    return {
        calendar: 'gregorian',
        year: date.getUTCFullYear(),
        month: date.getUTCMonth() + 1,
        day: date.getUTCDate(),
    };
}

function toEthiopian({ year, month, day }: CalendarDate): CalendarDate {
    const date = new Date(0);
    date.setUTCFullYear(year, month - 1, day);
    const days = (date.getTime() - cycleStart) / dayMs;
    const etYear = startYear + Math.floor((4 * days + 3) / cycleDays);
    const offset = days - daysBeforeYear(etYear);
    return {
        calendar: 'ethiopian',
        year: etYear,
        month: Math.floor(offset / 30) + 1,
        day: (offset % 30) + 1,
    };
}

export function convertDate(entered: CalendarDate) {
    const { day } = entered;
    if (!Number.isInteger(day) || day < 1 || day > daysInMonth(entered))
        return null;
    const gregorian =
        entered.calendar === 'gregorian' ? entered : toGregorian(entered);
    const ethiopian =
        entered.calendar === 'ethiopian' ? entered : toEthiopian(entered);
    if (ethiopian.year < 1 || gregorian.year > 9999) return null;
    const iso = [
        String(gregorian.year).padStart(4, '0'),
        String(gregorian.month).padStart(2, '0'),
        String(gregorian.day).padStart(2, '0'),
    ].join('-');
    return { entered, gregorian, ethiopian, iso };
}

export function adjacentMonth(date: CalendarDate, step: -1 | 1) {
    if (!convertDate(date)) return null;
    const months = date.calendar === 'ethiopian' ? 13 : 12;
    const index = date.month - 1 + step;
    const year = date.year + Math.floor(index / months);
    const month = ((index + months) % months) + 1;
    const last = daysInMonth({ calendar: date.calendar, year, month });
    const next = { ...date, year, month, day: Math.min(date.day, last) };
    return convertDate(next)?.entered ?? null;
}

export function calendarInZone(timeZone: string) {
    const formatter = new Intl.DateTimeFormat('en-GB', {
        calendar: 'gregory',
        numberingSystem: 'latn',
        timeZone,
        year: 'numeric',
        month: 'numeric',
        day: 'numeric',
    });
    return (value: string | Date) => {
        if (typeof value === 'string') {
            if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
                const [year, month, day] = value.split('-').map(Number);
                return convertDate({ calendar: 'gregorian', year, month, day });
            }
            if (!/T.*(Z|[+-]\d{2}:\d{2})$/.test(value)) return null;
        }
        const instant = new Date(value);
        if (!Number.isFinite(instant.getTime())) return null;
        const parts = formatter.formatToParts(instant);
        const read = (type: string) =>
            Number(parts.find((p) => p.type === type)?.value);
        return convertDate({
            calendar: 'gregorian',
            year: read('year'),
            month: read('month'),
            day: read('day'),
        });
    };
}

export function shift(iso: string, days: number) {
    const date = new Date(iso + 'T00:00:00Z');
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
}

export function weekIndex(iso: string) {
    return (new Date(iso + 'T00:00:00Z').getUTCDay() + 6) % 7;
}

export type CalendarView = 'month' | 'week' | 'day' | 'agenda';

// The API accepts inclusive local dates. The database owns the corresponding UTC ranges.
export function calendarWindow(date: CalendarDate, view: CalendarView) {
    const iso = convertDate(date)!.iso;
    const size =
        view === 'month'
            ? daysInMonth(date)
            : view === 'week'
              ? 7
              : view === 'day'
                ? 1
                : 31;
    const first =
        view === 'month'
            ? shift(iso, 1 - date.day)
            : view === 'week'
              ? shift(iso, -weekIndex(iso))
              : iso;
    const earliest = convertDate({
        calendar: 'ethiopian',
        year: 1,
        month: 1,
        day: 1,
    })!.iso;
    const from = first < earliest ? earliest : first;
    const last = shift(first, size - 1);
    const to = last.startsWith('+') ? '9999-12-31' : last;
    const length = 1 + (Date.parse(to) - Date.parse(from)) / dayMs;
    function adjacent(step: -1 | 1) {
        if (view !== 'month') {
            const target = shift(iso, step * size);
            return target < earliest ? null : target;
        }
        const month = adjacentMonth(date, step);
        return month ? convertDate(month)?.iso : null;
    }
    return { from, to, length, previous: adjacent(-1), next: adjacent(1) };
}

// Both editors preview the same Addis Ababa wall time. The request submits
// only the local date and time. Laravel validates the actual occupied range.
export function plannedSlot(date: string, time: string, minutes: number) {
    const startsAt = date + 'T' + time + ':00+03:00';
    return {
        startsAt,
        endsAt: new Date(Date.parse(startsAt) + minutes * 60000).toISOString(),
    };
}
