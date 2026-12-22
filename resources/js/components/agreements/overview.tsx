import { CalendarDays } from 'lucide-react';
import { weekdays } from '@/components/profiles/lessons';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { plannedSlot, weekIndex } from '@/lib/calendar';
import { localDate, monthNames } from '@/lib/translations';
import { period } from './plan';
import type { Terms } from './types';

export function Overview({ terms }: { terms: Terms }) {
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const { start, end, pattern, lessons } = terms;
    const whole = period(start, terms.unit, calendar);
    const day = localDate(start)![calendar];
    const date = (d: string) => format.date(d, calendar, t);
    const coverage =
        terms.unit === 'month' && whole.start === start && whole.end === end
            ? monthNames(calendar, t)[day.month - 1] + ' ' + day.year
            : start === end
              ? date(start)
              : date(start) + ' – ' + date(end);
    const windows = new Map<string, Set<number>>();
    for (const lesson of lessons) {
        const { startsAt, endsAt } = plannedSlot(
            lesson.date,
            lesson.time,
            lesson.minutes,
        );
        const duration =
            lesson.minutes % 60 === 0
                ? t('agHours', { count: lesson.minutes / 60 })
                : t('workMinutes', { count: lesson.minutes });
        const time =
            format.time(startsAt) +
            ' – ' +
            format.time(endsAt) +
            ' · ' +
            duration;
        const days = windows.get(time) ?? new Set<number>();
        days.add(weekIndex(lesson.date));
        windows.set(time, days);
    }
    return (
        <div className="space-y-2 text-sm">
            <h2 className="workspace-heading flex flex-wrap items-center gap-2">
                <CalendarDays
                    className="size-5 shrink-0 text-link"
                    aria-hidden
                />
                {t('agSchedule')}
                <span
                    data-test="plan-count"
                    data-count={lessons.length}
                    className="rounded-lg bg-secondary px-2 text-link"
                >
                    {format.number(lessons.length)}
                </span>
            </h2>
            <p className="font-semibold">
                {coverage} · {t(calendar)}
            </p>
            {[...windows].slice(0, 4).map(([time, days]) => (
                <p key={time}>
                    <strong>
                        {[...days]
                            .sort((a, b) => a - b)
                            .map((i) => t(weekdays[i]))
                            .join(', ')}
                    </strong>
                    <bdi className="block tabular-nums">{time}</bdi>
                </p>
            ))}
            {windows.size > 4 && <p>+ {format.number(windows.size - 4)}</p>}
            {lessons.length > 1 && (
                <p>
                    {t('workFrequency')} · {format.number(terms.frequency)}
                </p>
            )}
            {pattern && pattern.exclude.length > 0 && (
                <p className="rounded-md border p-2 font-medium">
                    {t('agExceptions')} · {pattern.exclude.map(date).join(', ')}
                </p>
            )}
        </div>
    );
}
