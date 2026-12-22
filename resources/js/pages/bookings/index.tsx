import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { useMemo, useState } from 'react';
import { useRead } from '@/components/agreements/transport';
import { Agenda, CalendarGrid } from '@/components/bookings/agenda';
import { Feedback } from '@/components/bookings/feedback';
import { Toolbar } from '@/components/bookings/toolbar';
import type { Choices } from '@/components/bookings/toolbar';
import type { Listing } from '@/components/bookings/types';
import { CalendarSwitcher } from '@/components/shared/display-controls';
import { Pagination } from '@/components/discovery/pagination';
import { Empty, Frame } from '@/components/workspace/presentation';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { calendarWindow } from '@/lib/calendar';
import { timeZone } from '@/lib/localization.json';
import { localDate } from '@/lib/translations';
import { index as agreements } from '@/routes/agreements';
import { listing, review } from '@/routes/bookings';

export default function Index() {
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const today = localDate(new Date())!.iso;
    const [selected, set] = useState<Choices>({
        view: 'agenda',
        date: today,
        page: 1,
        format: 'all',
        status: 'all',
    });
    const { date, view, status, page, format: mode } = selected;
    const range = calendarWindow(localDate(date)![calendar], view);
    const { from, to, length } = range;
    const query = useMemo(
        () => ({
            from,
            to,
            page,
            status: status === 'all' ? undefined : status,
            format: mode === 'all' ? undefined : mode,
        }),
        [from, to, page, status, mode],
    );
    const { result, reload } = useRead<Listing>(listing.url(), query);
    const data = result?.data;
    const days = Map.groupBy(
        data?.items ?? [],
        (item) => localDate(item.startsAt)!.iso,
    );
    const teaching = data?.items.some((item) => item.role === 'tutor');
    function choose(values: Partial<Choices>) {
        set({ ...selected, page: 1, ...values });
    }
    return (
        <Frame title={t('bkTitle')} tools={<CalendarSwitcher />}>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="font-medium text-muted-foreground">
                    {t('prZone')} · {timeZone}
                </p>
                <div className="flex flex-wrap items-center gap-x-4">
                    {data && data.ready.length > 0 && (
                        <a
                            href="#booking-ready"
                            className="action-link inline-flex min-h-11 items-center gap-1"
                        >
                            {t('bkReady')} · {format.number(data.ready.length)}
                        </a>
                    )}
                    {teaching && (
                        <Link
                            className="action-link inline-flex min-h-11 items-center"
                            href="/profile/tutor"
                        >
                            {t('prAvailability')}
                        </Link>
                    )}
                    <Link
                        className="action-link inline-flex min-h-11 items-center gap-1"
                        href={agreements.url()}
                    >
                        {t('agTitle')}
                        <ArrowUpRight aria-hidden className="size-4 shrink-0" />
                    </Link>
                </div>
            </div>
            <Toolbar
                selected={selected}
                range={range}
                today={today}
                choose={choose}
            />
            <Feedback notice={result?.fault} refresh={reload} />
            {!result && <p role="status">{t('loading')}</p>}
            {data && (
                <>
                    {(view === 'month' || view === 'week') && (
                        <CalendarGrid
                            days={days}
                            today={today}
                            selected={date}
                            select={(date) => {
                                choose({ date, view: 'day' });
                                document
                                    .getElementById('booking-range')
                                    ?.focus();
                            }}
                            from={from}
                            length={length}
                        />
                    )}
                    {days.size ? (
                        <Agenda days={days} />
                    ) : (
                        <Empty message={t('bkEmpty')} />
                    )}
                    <Pagination
                        label={t('bkTitle')}
                        page={page}
                        last={data.last}
                        go={(page) => choose({ page })}
                    />
                    {data.ready.length > 0 && (
                        <section
                            className="space-y-2"
                            data-test="booking-ready"
                            id="booking-ready"
                            tabIndex={-1}
                        >
                            <h2 className="workspace-heading">
                                {t('bkReady')}
                            </h2>
                            <ul className="divide-y rounded-xl border bg-card">
                                {data.ready.map((row) => (
                                    <li key={row.publicId}>
                                        <Link
                                            href={review.url(row.publicId)}
                                            className="flex flex-wrap items-center justify-between gap-2 rounded-xl p-4 hover:bg-secondary"
                                            data-test="booking-review"
                                        >
                                            <span>
                                                <strong>
                                                    <bdi>{row.title}</bdi>
                                                </strong>{' '}
                                                · {t('rqRevision')}{' '}
                                                {format.number(row.revision)}
                                            </span>
                                            <span className="action-link inline-flex items-center gap-1">
                                                {t('bkReservation')}
                                                <ArrowUpRight
                                                    className="size-4 shrink-0"
                                                    aria-hidden
                                                />
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </>
            )}
        </Frame>
    );
}
