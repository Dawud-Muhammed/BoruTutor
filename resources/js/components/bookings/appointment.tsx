import { weekIndex } from '@/lib/calendar';
import { CalendarCheck, CalendarClock, Clock3 } from 'lucide-react';
import { weekdays } from '@/components/profiles/lessons';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { localDate } from '@/lib/translations';
import { cn } from '@/lib/utils';
import { states } from './types';
import type { Session, Slot, Status } from './types';

export function DateLabel({ value }: { value: string }) {
    const {
        preferences: { calendar },
    } = useAppearance();
    const { t, format } = useLanguage();
    const day = localDate(value)!.iso;
    return (
        <time dateTime={day}>
            {t(weekdays[weekIndex(day)])}, {format.date(day, calendar, t)}
        </time>
    );
}
export function Hours({ slot }: { slot: Slot }) {
    const { format } = useLanguage();
    return (
        <span className="tabular-nums">
            <time dateTime={slot.startsAt}>{format.time(slot.startsAt)}</time> –{' '}
            {localDate(slot.startsAt)?.iso !== localDate(slot.endsAt)?.iso && (
                <DateLabel value={slot.endsAt} />
            )}{' '}
            <time dateTime={slot.endsAt}>{format.time(slot.endsAt)}</time>
        </span>
    );
}
export function When({ slot }: { slot: Slot }) {
    return (
        <div className="grid gap-1">
            <span className="font-semibold">
                <DateLabel value={slot.startsAt} />
            </span>
            <span className="font-bold text-link">
                <Hours slot={slot} />
            </span>
        </div>
    );
}
export function Lesson({ lesson }: { lesson: Session }) {
    const { format, t } = useLanguage();
    const minutes =
        (Date.parse(lesson.endsAt) - Date.parse(lesson.startsAt)) / 60000;
    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
                <span className="text-sm text-muted-foreground">
                    {t('agLesson', {
                        number: format.number(lesson.session + 1),
                    })}{' '}
                    · {t('workMinutes', { count: minutes })}
                </span>
                <When slot={lesson} />
            </div>
            {lesson.allocation != null && (
                <strong
                    className="tabular-nums"
                    data-santim={lesson.allocation}
                >
                    {format.etb(lesson.allocation)}
                </strong>
            )}
            {lesson.cancelled && <Badge status="cancelled" />}
        </div>
    );
}
export function Badge({ status }: { status: Status | 'pending' }) {
    const { t } = useLanguage();
    const confirmed = status === 'voluntary' || status === 'confirmed';
    const Icon = confirmed
        ? CalendarCheck
        : status === 'reserved'
          ? Clock3
          : CalendarClock;
    return (
        <span
            data-test="booking-status"
            data-status={status}
            className={cn(
                'inline-flex w-fit max-w-full items-center gap-1.5 rounded-md bg-muted px-2 py-1 text-sm font-semibold',
                confirmed
                    ? 'text-success'
                    : status === 'reserved'
                      ? 'bg-secondary text-link'
                      : ['review', 'pending'].includes(status)
                        ? 'text-destructive-foreground'
                        : 'text-muted-foreground',
            )}
        >
            <Icon className="size-4 shrink-0" aria-hidden />
            <span>
                {t(status === 'pending' ? 'bkPending' : states[status])}
            </span>
        </span>
    );
}
