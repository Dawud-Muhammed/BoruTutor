import type { Desk, Lesson, Terms } from './types';

export function shift(iso: string, days: number) {
    const date = new Date(iso + 'T00:00:00Z');
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
}

// The accepted offer has a duration and proposed hours, not dated occurrences.
// Start from requested weekdays. The parties review each date before publishing.
export function initial(desk: Desk): Terms {
    const existing = desk.draft ?? desk.history[0]?.terms;
    if (existing) return existing;
    const s = desk.source;
    const lessons: Lesson[] = [];
    let date = s.start;
    for (let i = 0; i < Math.min(128, s.sessions); i++) {
        for (
            let d = 0;
            d < 6 &&
            s.days.length &&
            !s.days.includes(new Date(date).getUTCDay() || 7);
            d++
        )
            date = shift(date, 1);
        lessons.push({ date, time: s.time, minutes: s.minutes });
        date = shift(date, 1);
    }
    return {
        currency: 'ETB',
        unit: s.unit,
        amount: desk.voluntary ? '0.00' : s.amount,
        per_person: !desk.voluntary && s.per_person,
        grouping: 'together',
        frequency: s.frequency,
        start: s.start,
        end: lessons[lessons.length - 1].date,
        lessons,
    };
}
export function manual(terms: Terms, free: boolean) {
    return (
        !free &&
        terms.lessons.length > 1 &&
        ['week', 'month'].includes(terms.unit)
    );
}
export function payload(terms: Terms, free: boolean): Terms {
    if (manual(terms, free)) return terms;
    return {
        ...terms,
        lessons: terms.lessons.map(({ date, time, minutes }) => ({
            date,
            time,
            minutes,
        })),
    };
}
