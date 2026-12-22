import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { kinds } from '@/components/agreements/types';
import { weekdays } from '@/components/profiles/lessons';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { shift, weekIndex } from '@/lib/calendar';
import { localDate } from '@/lib/translations';
import { cn } from '@/lib/utils';
import { show } from '@/routes/bookings';
import { Badge, DateLabel, Hours } from './appointment';
import { states } from './types';
import type { Appointment } from './types';

function Entry({
    item,
    compact = false,
}: {
    item: Appointment;
    compact?: boolean;
}) {
    const { t, format } = useLanguage();
    const status = item.cancelled ? 'cancelled' : item.status;
    const subjects = item.subjects.map((key) => t(key)).join(' · ');
    return (
        <Link
            data-test="booking-session"
            data-id={item.publicId}
            data-session={item.session}
            href={show.url(item.publicId)}
            className={cn(
                'group flex flex-wrap items-center gap-2 rounded-lg p-3 hover:bg-secondary',
                compact
                    ? 'grid gap-0 rounded-md border-s-2 bg-muted p-1.5 text-sm'
                    : 'justify-between',
                compact &&
                    (status === 'reserved'
                        ? 'border-link bg-secondary'
                        : status === 'confirmed' || status === 'voluntary'
                          ? 'border-success'
                          : 'border-input'),
            )}
        >
            {compact ? (
                <div>
                    <span className="block font-bold tabular-nums">
                        {format.time(item.startsAt)}
                    </span>
                    <p className="font-medium group-hover:underline">
                        {subjects || item.title}
                    </p>
                    <span className="sr-only">
                        {item.title} <Hours slot={item} />
                    </span>
                    <span className="block text-xs text-muted-foreground">
                        {t(states[status])}
                    </span>
                    {item.pending && (
                        <span className="text-xs font-semibold text-destructive-foreground">
                            {t('bkPending')}
                        </span>
                    )}
                </div>
            ) : (
                <>
                    <span className="text-lg font-bold text-link">
                        <Hours slot={item} />
                    </span>
                    <div className="min-w-0 flex-1 basis-56">
                        <p className="font-bold group-hover:underline">
                            <bdi>{item.title}</bdi>
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {subjects && subjects + ' · '}
                            {t(kinds[item.kind])} · {t(item.format)}
                        </p>
                        <p className="text-sm">
                            {item.role === 'tutor' ? (
                                t('bkTeaching')
                            ) : (
                                <>
                                    {t('tutor')} · <bdi>{item.tutor}</bdi>
                                </>
                            )}
                            {item.role === 'payer' && ' · ' + t('bkPayer')}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge status={status} />
                        {item.pending && <Badge status="pending" />}
                    </div>
                    <span className="inline-flex items-center gap-1 text-sm font-semibold text-link">
                        {t('details')}
                        <ArrowUpRight className="size-4 shrink-0" aria-hidden />
                    </span>
                </>
            )}
        </Link>
    );
}
type Days = Map<string, Appointment[]>;
export function Agenda({ days }: { days: Days }) {
    return (
        <div className="space-y-4" data-test="booking-list">
            {Array.from(days, ([date, items]) => (
                <section key={date} className="space-y-2">
                    <h2 className="text-base font-bold">
                        <DateLabel value={date} />
                    </h2>
                    <ul className="divide-y rounded-xl border bg-card shadow-xs">
                        {items.map((item) => (
                            <li key={item.publicId + ':' + item.session}>
                                <Entry item={item} />
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
        </div>
    );
}
type GridProps = {
    days: Days;
    from: string;
    length: number;
    today: string;
    selected: string;
    select: (iso: string) => void;
};
export function CalendarGrid({
    days,
    from,
    length,
    today,
    selected,
    select,
}: GridProps) {
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    return (
        <div className="@container space-y-3" data-test="booking-grid">
            <div className="hidden rounded-xl border bg-muted @min-[44rem]:block">
                <div className="grid grid-cols-7 divide-x">
                    {weekdays.map((key) => (
                        <div
                            key={key}
                            className="p-2 text-center text-sm font-semibold text-muted-foreground"
                        >
                            {t(key)}
                        </div>
                    ))}
                </div>
                <div className="grid grid-cols-7">
                    {Array.from({ length }, (_, i) => {
                        const date = shift(from, i);
                        const active = date === selected;
                        const entries = days.get(date);
                        const label =
                            t(weekdays[weekIndex(date)]) +
                            ', ' +
                            format.date(date, calendar, t);
                        return (
                            <div
                                key={date}
                                className={cn(
                                    'min-h-24 min-w-0 space-y-1 border-s border-t bg-card p-1',
                                    active && 'ring-2 ring-link ring-inset',
                                )}
                                style={
                                    i === 0
                                        ? {
                                              gridColumnStart:
                                                  weekIndex(from) + 1,
                                          }
                                        : undefined
                                }
                            >
                                <button
                                    type="button"
                                    onClick={() => select(date)}
                                    aria-current={
                                        date === today ? 'date' : undefined
                                    }
                                    aria-pressed={active}
                                    aria-label={label}
                                    className={cn(
                                        'min-h-9 min-w-9 rounded-full px-2 font-semibold hover:bg-secondary hover:text-link',
                                        date === today &&
                                            'bg-primary text-primary-foreground',
                                    )}
                                >
                                    {format.number(
                                        localDate(date)![calendar].day,
                                    )}
                                </button>
                                {entries?.map((item) => (
                                    <Entry
                                        compact
                                        key={item.publicId + ':' + item.session}
                                        item={item}
                                    />
                                ))}
                            </div>
                        );
                    })}
                </div>
            </div>
            <div className="hidden flex-wrap gap-2 @min-[44rem]:flex">
                <Badge status="reserved" />
                <Badge status="voluntary" />
                <Badge status="confirmed" />
                <Badge status="pending" />
            </div>
        </div>
    );
}
