import { units, weekdays } from '@/components/profiles/lessons';
import { Timestamp } from '@/components/shared/timestamp';
import { useLanguage } from '@/hooks/use-language';
import type { LabelKey } from '@/types/workspace';
import type { Need, Offer, Terms } from './types';

const kinds = {
    self: 'workSingle',
    linked: 'workSingle',
    family: 'workFamily',
    group: 'workGroup',
} as const;
export function NeedSummary({ need }: { need: Need }) {
    const { t, format } = useLanguage();
    return (
        <section className="min-w-0 rounded-xl border bg-card p-4 wrap-anywhere">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">
                    <bdi>{need.title}</bdi>
                </h2>
                <p className="text-sm">
                    {t('ofRequest')} {format.number(need.revision)}
                </p>
            </div>
            <div className="mt-2 grid gap-3 text-sm sm:grid-cols-2">
                <div className="space-y-1">
                    <p className="font-semibold">
                        {t(kinds[need.kind])} · {t('workLearners')}{' '}
                        {format.number(need.learner_count)}
                    </p>
                    <p>
                        {need.pairs
                            .map((p) => t(p.subject) + ' · ' + t(p.grade))
                            .join(' / ')}
                    </p>
                    <p>
                        {t(need.language)} · {t(need.method)} · {t(need.format)}{' '}
                        {need.area && t(need.area)}
                    </p>
                    {need.support.length > 0 && (
                        <p>
                            {t('findSupport')} ·{' '}
                            {need.support.map((s) => t(s)).join(' · ')}
                        </p>
                    )}
                    {need.customer && (
                        <p>
                            {t('familyCustomer')} · <bdi>{need.customer}</bdi>
                        </p>
                    )}
                    {need.payer && (
                        <p>
                            {t('familyPayer')} · <bdi>{need.payer}</bdi>
                        </p>
                    )}
                </div>
                <div className="space-y-1">
                    <p className="font-semibold">
                        {t('workBudget')} · {format.etb(need.amount_santim)} ·{' '}
                        {t(units[need.unit])} ·{' '}
                        {t(need.per_person ? 'workEach' : 'ofFlat')}
                    </p>
                    <p>
                        {t('workSchedule')} ·{' '}
                        {need.days.map((d) => t(weekdays[d - 1])).join(' · ')}{' '}
                        {need.hours}
                    </p>
                    <p>
                        {t('workStart')} ·{' '}
                        <Timestamp value={need.start_date} dateOnly />
                    </p>
                    <p>
                        {t('workSessions')} {format.number(need.sessions)} ×{' '}
                        {t('workMinutes', {
                            count: need.duration,
                        })}{' '}
                        · {t('workFrequency')} {format.number(need.frequency)}
                    </p>
                </div>
            </div>
            <details className="mt-2 text-sm">
                <summary className="cursor-pointer font-semibold text-link">
                    {t('rqBrief')}
                </summary>
                <p className="mt-1 whitespace-pre-line">{need.brief}</p>
                <p>{need.objective}</p>
            </details>
        </section>
    );
}
const labels: Record<keyof Terms, LabelKey> = {
    amount: 'ofAmount',
    unit: 'prUnit',
    minutes: 'ofDuration',
    sessions: 'workSessions',
    frequency: 'workFrequency',
    per_person: 'workEach',
    schedule: 'ofSchedule',
    approach: 'ofApproach',
    message: 'ofMessage',
    clarification: 'ofClarify',
    format: 'workType',
    support: 'siteInclusion',
};
export function Quote({
    terms: q,
    total,
    count,
}: {
    terms: Terms;
    total: number;
    count: number;
}) {
    const { format, t } = useLanguage();
    const detail: [LabelKey, string][] = [
        ['workType', t(q.format)],
        [
            'workSessions',
            format.number(q.sessions) +
                ' × ' +
                t('workMinutes', { count: q.minutes }),
        ],
        ['workFrequency', format.number(q.frequency)],
        ['ofSchedule', q.schedule],
        ['ofApproach', q.approach],
        ['siteInclusion', q.support.map((key) => t(key)).join(' · ')],
        ['ofMessage', q.message],
        ['ofClarify', q.clarification ?? ''],
    ];
    return (
        <div className="min-w-0 space-y-3 wrap-anywhere">
            <div className="rounded-lg bg-secondary p-3 text-secondary-foreground">
                <p className="text-sm font-medium">
                    {q.amount} ETB · {t(units[q.unit])} ·{' '}
                    {q.per_person
                        ? t('workEach') + ' × ' + format.number(count)
                        : t('ofFlat')}
                </p>
                <p className="text-sm">
                    {t('ofTotal')}{' '}
                    <strong className="text-lg tabular-nums">
                        {format.etb(total)}
                    </strong>
                </p>
            </div>
            <dl className="space-y-2 text-sm">
                {detail.map(([label, value]) =>
                    value ? (
                        <div key={label}>
                            <dt className="font-semibold">{t(label)}</dt>
                            <dd className="whitespace-pre-wrap">
                                <bdi>{value}</bdi>
                            </dd>
                        </div>
                    ) : null,
                )}
            </dl>
        </div>
    );
}
export function History({ offers }: { offers: Offer[] }) {
    const { t, format } = useLanguage();
    return (
        <details data-test="offer-history">
            <summary className="cursor-pointer py-2 font-semibold text-link">
                {t('ofHistory')} · {format.number(offers.length)}
            </summary>
            <ol className="divide-y">
                {offers.map((offer, i) => {
                    const old = offers[i + 1]?.terms;
                    const changed = old
                        ? (Object.keys(labels) as (keyof Terms)[])
                              .filter(
                                  (k) =>
                                      JSON.stringify(old[k]) !==
                                      JSON.stringify(offer.terms[k]),
                              )
                              .map((k) => t(labels[k]))
                        : [];
                    return (
                        <li
                            key={offer.version}
                            className="space-y-2 py-3 text-sm"
                            data-test="offer-revision"
                        >
                            <p className="font-semibold">
                                {t(
                                    offer.side === 'customer'
                                        ? 'ofCounter'
                                        : 'tutor',
                                )}{' '}
                                · {t('ofVersion')}{' '}
                                {format.number(offer.version)}
                            </p>
                            <p>
                                {t('ofRequest')} {format.number(offer.revision)}{' '}
                                · <Timestamp value={offer.date} />
                            </p>
                            {changed.length > 0 && (
                                <p>
                                    {t('ofChanges')} · {changed.join(' · ')}
                                </p>
                            )}
                            <Quote {...offer} />
                        </li>
                    );
                })}
            </ol>
        </details>
    );
}
