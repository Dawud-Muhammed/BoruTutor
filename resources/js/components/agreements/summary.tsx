import { plannedSlot } from '@/lib/calendar';
import { ReceiptText } from 'lucide-react';
import type { ReactNode } from 'react';
import { units } from '@/components/profiles/lessons';
import { Timestamp } from '@/components/shared/timestamp';
import { roundingLabels } from '@/components/workspace/commission-breakdown';
import { useLanguage } from '@/hooks/use-language';
import type { LabelKey } from '@/types/workspace';
import { localDate } from '@/lib/translations';
import { Overview } from './overview';
import type { Quote, Terms } from './types';

export const card =
    'min-w-0 rounded-xl border bg-card p-[min(4vw,1.25rem)] shadow-xs';
export const grid =
    'grid grid-cols-[repeat(auto-fit,minmax(min(100%,12rem),1fr))] gap-4';
export function Line({
    label,
    children,
}: {
    label: LabelKey;
    children: ReactNode;
}) {
    const { t } = useLanguage();
    return (
        <div className="flex flex-wrap items-baseline justify-between gap-x-2 py-1">
            <dt className="text-sm text-muted-foreground">{t(label)}</dt>
            <dd className="font-semibold tabular-nums">{children}</dd>
        </div>
    );
}

export function Price({
    terms,
    quote,
    count,
    approver,
}: {
    terms: Terms;
    quote: Quote;
    count: number;
    approver: string;
}) {
    const { t, format } = useLanguage();
    const minutes = terms.lessons.reduce((n, l) => n + l.minutes, 0);
    return (
        <div className="@container space-y-3" data-test="agreement-price">
            <h2 className="workspace-heading flex items-center gap-2 text-base @min-[10rem]:text-xl">
                <ReceiptText
                    aria-hidden
                    className="hidden size-5 shrink-0 text-link @min-[10rem]:block"
                />
                {t('agPrice')}
            </h2>
            <div className="rounded-lg bg-secondary px-[min(3vw,0.75rem)] py-3 text-secondary-foreground">
                <dl>
                    <dt className="text-sm font-semibold">{t('feePayer')}</dt>
                    <dd
                        className="text-base font-bold tracking-tight tabular-nums @min-[12rem]:text-2xl"
                        data-test="fee-total"
                        data-santim={quote.total}
                    >
                        <span>{format.etb(quote.total)}</span>
                    </dd>
                </dl>
                <p className="mt-1 text-sm font-medium">
                    {t(units[terms.unit])} ·{' '}
                    {t(terms.per_person ? 'workEach' : 'ofFlat')}
                </p>
                <p className="text-sm tabular-nums">
                    {format.etb(quote.rate)}
                    {terms.per_person && <> × {format.number(count)}</>}
                    {terms.unit === 'hour' && (
                        <>
                            {' '}
                            × {format.number(minutes)} / 60 · {t('feeHalfUp')}
                        </>
                    )}
                </p>
            </div>
            <dl>
                <Line label="feePlatform">
                    {quote.policy && (
                        <span className="text-sm font-normal">
                            {format.percent(quote.policy.rateBps / 10000)}{' '}
                            ·{' '}
                        </span>
                    )}
                    <bdi
                        data-test="fee-commission"
                        data-santim={quote.commission}
                    >
                        {quote.commission !== null
                            ? format.etb(quote.commission)
                            : '—'}
                    </bdi>
                </Line>
                <Line label="feeTutor">
                    <bdi data-test="fee-net" data-santim={quote.net}>
                        {quote.net !== null ? format.etb(quote.net) : '—'}
                    </bdi>
                </Line>
                <Line label="agApprover">
                    <bdi>{approver}</bdi>
                </Line>
            </dl>
            {quote.policy && (
                <details className="space-y-1 border-t text-sm text-muted-foreground">
                    <summary className="min-h-11 cursor-pointer py-3 font-medium text-link">
                        {t('feePolicy')}
                    </summary>
                    <p className="font-medium text-foreground">
                        {t('feePolicy')} {format.number(quote.policy.version)} ·{' '}
                        {t(roundingLabels[quote.policy.rounding])}
                    </p>
                    <p>{t('feeBasis')}</p>
                </details>
            )}
            {quote.total === 0 && <p className="text-sm">{t('feeFree')}</p>}
        </div>
    );
}

export function Schedule({
    terms,
    quote,
    zone,
}: {
    terms: Terms;
    quote: Quote;
    zone: string;
}) {
    const { t, format } = useLanguage();
    return (
        <section className={card + ' space-y-3'} data-test="agreement-schedule">
            <Overview terms={terms} />
            <p className="text-sm text-muted-foreground">{zone}</p>
            {quote.units.length > 0 && (
                <p className="font-medium text-link">
                    {t(
                        terms.grouping === 'together'
                            ? 'agTogether'
                            : 'agSeparate',
                    )}
                </p>
            )}
            <details>
                <summary
                    data-test="plan-details"
                    className="min-h-11 cursor-pointer py-3 font-medium text-link"
                >
                    {t('agDetails')}
                </summary>
                <ol className="divide-y border-y">
                    {terms.lessons.map((lesson, i) => {
                        const { startsAt: start, endsAt: end } = plannedSlot(
                            lesson.date,
                            lesson.time,
                            lesson.minutes,
                        );
                        const unit = quote.units[i];
                        return (
                            <li
                                key={i}
                                className="py-3"
                                data-test="agreement-lesson"
                            >
                                <div className="flex flex-wrap items-baseline justify-between gap-2">
                                    <span>
                                        <strong>
                                            {t('agLesson', {
                                                number: String(i + 1),
                                            })}
                                        </strong>{' '}
                                        ·{' '}
                                        <Timestamp
                                            value={lesson.date}
                                            dateOnly
                                        />
                                    </span>
                                    <bdi
                                        className="font-bold tabular-nums"
                                        data-santim={quote.allocations[i]}
                                    >
                                        {format.etb(quote.allocations[i])}
                                    </bdi>
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    <time dateTime={start}>{lesson.time}</time>{' '}
                                    –{' '}
                                    {localDate(end)?.iso === lesson.date ? (
                                        <time dateTime={end}>
                                            {format.time(end)}
                                        </time>
                                    ) : (
                                        <Timestamp value={end} />
                                    )}{' '}
                                    ·{' '}
                                    {t('workMinutes', {
                                        count: lesson.minutes,
                                    })}
                                </p>
                                {quote.units.length > 1 &&
                                    unit.commission !== null &&
                                    unit.net !== null && (
                                        <p className="text-sm">
                                            {t('feePlatform')}{' '}
                                            {format.etb(unit.commission)} ·{' '}
                                            {t('feeTutor')}{' '}
                                            {format.etb(unit.net)}
                                        </p>
                                    )}
                            </li>
                        );
                    })}
                </ol>
            </details>
            {quote.total > 0 && (
                <p className="text-sm text-muted-foreground">{t('agFrozen')}</p>
            )}
        </section>
    );
}
