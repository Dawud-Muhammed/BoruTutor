import { MessageEntry } from '@/components/messages/entry';
import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { card } from '@/components/agreements/summary';
import { post, useRead } from '@/components/agreements/transport';
import { Badge, Lesson } from '@/components/bookings/appointment';
import { Cancellation } from '@/components/bookings/cancellation';
import { Context } from '@/components/bookings/context';
import { bookingFault, denied, Feedback } from '@/components/bookings/feedback';
import type { Notice } from '@/components/bookings/feedback';
import { History, Pending } from '@/components/bookings/history';
import { Proposal } from '@/components/bookings/proposal';
import type { Decision, Detail } from '@/components/bookings/types';
import { CalendarSwitcher } from '@/components/shared/display-controls';
import { Timestamp } from '@/components/shared/timestamp';
import { Button } from '@/components/ui/button';
import { Frame } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { index, read, review, store } from '@/routes/bookings';

export default function Show({ publicId }: { publicId: string }) {
    return <Booking key={publicId} publicId={publicId} />;
}

function Booking({ publicId }: { publicId: string }) {
    const { t } = useLanguage();
    const { scope, result, reload } = useRead<Detail>(read.url(publicId));
    const lock = useRef(false);
    const [busy, setBusy] = useState(false);
    const [message, notify] = useState<Notice>();
    const notice = result?.fault ?? message;
    const data =
        notice !== 'saved' && denied(notice) ? undefined : result?.data;
    const active = data?.sessions.filter((s) => !s.cancelled) ?? [];
    const controls = { busy, save };

    useEffect(() => {
        if (!data?.expiresAt) return;
        const delay = Date.parse(data.expiresAt) - Date.parse(data.serverNow);
        if (!(delay > 0)) return;
        const start = performance.now();
        const check = () => {
            if (!lock.current && performance.now() - start >= delay) reload();
        };
        const timer = setTimeout(check, Math.min(delay + 500, 2147483647));
        window.addEventListener('online', check);
        window.addEventListener('focus', check);
        return () => {
            clearTimeout(timer);
            window.removeEventListener('online', check);
            window.removeEventListener('focus', check);
        };
    }, [data, reload]);

    async function save(decision: Decision) {
        if (!data || lock.current) return;
        lock.current = true;
        setBusy(true);
        notify(undefined);
        const { fault } = await post(store.url(publicId), scope, {
            version: data.version,
            ...decision,
        });
        const error = fault?.fields?.form;
        const conflict =
            (decision.operation === 'accept' ||
                decision.operation === 'propose') &&
            (error === 'bkConflict' || error === 'bkUnavailable');
        if (
            !fault ||
            error === 'bkExpired' ||
            (decision.operation === 'accept' && conflict)
        )
            reload();
        notify(
            conflict
                ? { error: 'bkChangeConflict' }
                : fault
                  ? bookingFault(decision, fault)
                  : 'saved',
        );
        setBusy(false);
        lock.current = false;
    }

    return (
        <Frame
            title={data?.title ?? t('bkDetails')}
            pageTitle={t('bkDetails')}
            parent={{ name: t('bkTitle'), url: index.url() }}
            tools={<CalendarSwitcher />}
        >
            <Feedback
                notice={notice}
                refresh={() => {
                    notify(undefined);
                    reload();
                }}
            />
            {!result && <p role="status">{t('loading')}</p>}
            {data && (
                <div
                    className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)]"
                    key={data.version}
                    data-test="booking-details"
                >
                    <div className="min-w-0 space-y-4">
                        <section className={card + ' space-y-4'}>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="workspace-heading">
                                    {t('bkDetails')} #{publicId.slice(0, 8)}
                                </h2>
                                <Badge status={data.status} />
                                <MessageEntry source={data.messageContext} />
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {t('prZone')} · {data.timezone}
                            </p>
                            {data.expiresAt && (
                                <div className="space-y-1 rounded-lg bg-secondary p-[min(3vw,1rem)] text-sm">
                                    <p>{t('bkPayment')}</p>
                                    {data.expiresAt && (
                                        <p
                                            className="font-bold text-link"
                                            data-test="booking-expiry"
                                        >
                                            {t('expires')} ·{' '}
                                            <Timestamp value={data.expiresAt} />
                                        </p>
                                    )}
                                </div>
                            )}
                            {data.status === 'review' && (
                                <p role="status">{t('bkReviewHint')}</p>
                            )}
                            {data.canRenew && (
                                <div className="space-y-2">
                                    <p>{t('bkExpired')}</p>
                                    <Button asChild>
                                        <Link href={review.url(data.agreement)}>
                                            {t('bkRenew')}
                                        </Link>
                                    </Button>
                                </div>
                            )}
                            {data.sessions.map((lesson) => {
                                const pending = data.changes?.find(
                                    (c) =>
                                        c.session === lesson.session &&
                                        c.status === 'pending',
                                );
                                const edit =
                                    data.canManage &&
                                    !lesson.cancelled &&
                                    Date.parse(lesson.startsAt) >
                                        Date.parse(data.serverNow);
                                return (
                                    <div
                                        key={lesson.session}
                                        className="space-y-3 border-t pt-3"
                                    >
                                        <Lesson lesson={lesson} />
                                        {pending ? (
                                            <Pending
                                                change={pending}
                                                data={data}
                                                controls={controls}
                                            />
                                        ) : (
                                            edit && (
                                                <Proposal
                                                    data={data}
                                                    lesson={lesson}
                                                    controls={controls}
                                                />
                                            )
                                        )}
                                        {edit && active.length > 1 && (
                                            <Cancellation
                                                data={data}
                                                lesson={lesson}
                                                controls={controls}
                                            />
                                        )}
                                    </div>
                                );
                            })}
                            <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    disabled={busy}
                                    onClick={() => {
                                        notify(undefined);
                                        reload();
                                    }}
                                >
                                    {t('bkRefresh')}
                                </Button>
                                {data.canManage &&
                                    active.length > 0 &&
                                    active.every(
                                        (s) =>
                                            Date.parse(s.startsAt) >
                                            Date.parse(data.serverNow),
                                    ) && (
                                        <Cancellation
                                            data={data}
                                            controls={controls}
                                        />
                                    )}
                            </div>
                        </section>
                        <History data={data} />
                    </div>
                    <Context source={data} />
                </div>
            )}
        </Frame>
    );
}
