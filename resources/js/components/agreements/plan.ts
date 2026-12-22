import { calendarWindow, shift, weekIndex } from '@/lib/calendar';
import type { Calendar } from '@/lib/calendar';
import { localDate } from '@/lib/translations';
import type { Desk, Lesson, Pattern, Proposal, Terms } from './types';

export function initial(desk: Desk): Terms {
    if (desk.draft) return desk.draft;
    const existing = desk.history[0]?.terms;
    // A prior choice of equal amounts belongs only to its own revision.
    if (existing?.pattern)
        return { ...existing, pattern: { ...existing.pattern, split: false } };
    if (existing) return existing;
    const s = desk.source;
    // This is one suggested lesson. Free weekdays remain alternatives until
    // the author explicitly chooses which ones repeat.
    const first = { date: s.start, time: s.time, minutes: s.minutes };
    return {
        currency: 'ETB',
        unit: s.unit,
        amount: desk.voluntary ? '0.00' : s.amount,
        per_person: !desk.voluntary && s.per_person,
        grouping: 'together',
        frequency: 1,
        start: first.date,
        end: first.date,
        lessons: [first],
        pattern: template('single', first),
    };
}

export function template(kind: Pattern['kind'], lesson: Lesson): Pattern {
    const [h, m] = lesson.time.split(':').map(Number);
    const total = 60 * h + m + lesson.minutes;
    const to =
        total < 1440
            ? [Math.floor(total / 60), total % 60]
                  .map((n) => String(n).padStart(2, '0'))
                  .join(':')
            : '';
    return {
        kind,
        from: lesson.time,
        to,
        days: [],
        times: [],
        exclude: [],
        split: false,
    };
}

export function period(start: string, unit: Terms['unit'], calendar: Calendar) {
    const day = localDate(start)?.[calendar];
    if (unit === 'month' && day) {
        const { from, to } = calendarWindow(day, 'month');
        return { start: from, end: to };
    }
    const last = day && unit !== 'session' ? shift(start, 6) : start;
    return { start, end: last.startsWith('+') ? '9999-12-31' : last };
}

// Only for the date toggles. The server expands the pattern independently
// and returns the exact reviewed dates, duration and allocations.
export function choices(
    start: string,
    end: string,
    days: number[],
    max: number,
) {
    const dates: string[] = [];
    if (!days.length || !localDate(start) || !localDate(end)) return dates;
    for (let date = start; date <= end; date = shift(date, 1)) {
        if (days.includes(weekIndex(date) + 1)) dates.push(date);
        if (dates.length > 2 * max || date === '9999-12-31') break;
    }
    return dates;
}

export function manual(terms: Terms, free: boolean) {
    return (
        !free &&
        terms.lessons.length > 1 &&
        ['week', 'month'].includes(terms.unit)
    );
}

export function payload(terms: Terms, free: boolean): Proposal {
    const { pattern, lessons, frequency, ...basis } = terms;
    if (pattern) return { ...basis, pattern };
    return {
        ...basis,
        frequency,
        lessons: manual(terms, free)
            ? lessons
            : lessons.map(({ date, time, minutes }) => ({
                  date,
                  time,
                  minutes,
              })),
    };
}
