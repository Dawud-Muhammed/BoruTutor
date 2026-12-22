import { weekdays } from '@/components/profiles/lessons';
import { useLanguage } from '@/hooks/use-language';
import type { Terms } from './terms';

export type DayWindow = { day: number; start: string; end: string };
export type Availability = { flexible: boolean; windows: DayWindow[] };

export function preferred(data: Terms): Availability {
    return {
        flexible: data.availability?.flexible ?? false,
        windows:
            data.availability?.times ??
            data.days.map((day) => ({
                day,
                start: data.start,
                end: data.end,
            })),
    };
}

export function AvailabilitySummary({
    availability,
    compact = false,
}: {
    availability: Availability;
    compact?: boolean;
}) {
    const { t } = useLanguage();
    const groups = new Map<string, string[]>();
    for (const { day, start, end } of availability.windows) {
        const range = start && end ? start + '–' + end : '…';
        const days = groups.get(range) ?? [];
        days.push(t(weekdays[day - 1]));
        groups.set(range, days);
    }
    const or = ' ' + t('rqOr') + ' ';
    return (
        <span data-test="availability" className="min-w-0 wrap-anywhere">
            {availability.flexible ? (
                t('rqFlexible')
            ) : groups.size === 0 ? (
                t('rqOption')
            ) : (
                <>
                    {[...groups].map(([time, days], i) => (
                        <span
                            className={compact ? undefined : 'block'}
                            key={time}
                        >
                            {i > 0 && or}
                            {days.join(or)}{' '}
                            <bdi
                                className={
                                    compact
                                        ? undefined
                                        : 'inline-block max-w-full'
                                }
                            >
                                {time}
                            </bdi>
                        </span>
                    ))}{' '}
                    <span className="text-muted-foreground">{t('rqZone')}</span>
                </>
            )}
        </span>
    );
}

const lengths = { 60: 'rqHour', 90: 'rqHalf', 120: 'rqTwoHours' } as const;

export function useLessonLength() {
    const { t, format } = useLanguage();
    return (minutes: number) => {
        if (minutes === 60 || minutes === 90 || minutes === 120)
            return t(lengths[minutes]);
        if (minutes < 60) return t('workMinutes', { count: minutes });
        const hours = Math.floor(minutes / 60);
        const rest = minutes % 60;
        const label =
            hours === 1
                ? t('rqHour')
                : format.number(hours) + ' ' + t('rqHours');
        return rest ? label + ' ' + t('workMinutes', { count: rest }) : label;
    };
}

export function LessonSummary({
    lesson,
}: {
    lesson: Pick<Terms, 'duration' | 'frequency' | 'sessions'>;
}) {
    const { t, format } = useLanguage();
    const length = useLessonLength();
    return (
        <span data-test="lesson-intent">
            {lesson.sessions === 1
                ? t('rqLesson')
                : t('workSessions') + ' ' + format.number(lesson.sessions)}
            {' · '}
            {length(lesson.duration)}
            {lesson.sessions > 1 && (
                <span className="block">
                    {t('workFrequency')} {format.number(lesson.frequency)}
                </span>
            )}
        </span>
    );
}
