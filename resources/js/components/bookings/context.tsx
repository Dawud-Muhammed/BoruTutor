import { Link } from '@inertiajs/react';
import { ArrowUpRight, Users } from 'lucide-react';
import { Line, card } from '@/components/agreements/summary';
import { kinds } from '@/components/agreements/types';
import { useLanguage } from '@/hooks/use-language';
import { show as agreement } from '@/routes/agreements';
import { index as groups } from '@/routes/groups';
import type { Source } from './types';

export function Context({ source }: { source: Source }) {
    const { t, format } = useLanguage();
    return (
        <section
            className={card + ' space-y-3'}
            data-test="booking-participants"
        >
            <h2 className="workspace-heading flex items-center gap-2">
                <Users aria-hidden className="size-5 shrink-0 text-link" />
                {t(kinds[source.kind])}
            </h2>
            <p>
                {t(source.format)}
                {source.area && ' · ' + t(source.area)}
            </p>
            <dl className="divide-y">
                {(
                    [
                        ['tutor', 'tutor'],
                        ['customer', 'familyCustomer'],
                        ['payer', 'bkPayer'],
                        ['approver', 'agApprover'],
                    ] as const
                ).map(
                    ([key, label]) =>
                        source[key] && (
                            <Line key={key} label={label}>
                                <bdi>{source[key]}</bdi>
                            </Line>
                        ),
                )}
                {source.total != null && (
                    <Line label="total">
                        <bdi
                            data-test="booking-total"
                            data-santim={source.total}
                            className="text-xl font-bold tabular-nums"
                        >
                            {format.etb(source.total)}
                        </bdi>
                    </Line>
                )}
            </dl>
            {!!source.learners?.length && (
                <div className="space-y-2 border-t pt-3">
                    <h3 className="font-bold">
                        {t('workLearners')} ·{' '}
                        {format.number(source.learners.length)}
                    </h3>
                    <ol className="space-y-1 text-sm">
                        {source.learners.map((learner) => (
                            <li
                                key={learner.number}
                                data-test="booking-learner"
                            >
                                <strong>
                                    {format.number(learner.number)}.{' '}
                                </strong>
                                {learner.pairs
                                    .map(
                                        (p) =>
                                            t(p.subject) + ' · ' + t(p.grade),
                                    )
                                    .join(' / ')}
                            </li>
                        ))}
                    </ol>
                </div>
            )}
            {source.kind === 'group' && source.role !== 'tutor' && (
                <Link
                    href={groups.url()}
                    className="action-link inline-flex min-h-11 items-center"
                >
                    {t('sgConcern')}
                </Link>
            )}
            {['customer', 'tutor'].includes(source.role) && (
                <Link
                    className="action-link flex min-h-11 items-center gap-1 border-t pt-2"
                    href={agreement.url(source.agreement)}
                >
                    {t('agOpen')} · {t('rqRevision')}{' '}
                    {format.number(source.revision)}
                    <ArrowUpRight className="size-4 shrink-0" aria-hidden />
                </Link>
            )}
            {source.conditions && (
                <div className="space-y-2 border-t pt-3">
                    <h3 className="font-semibold">{t('comConditions')}</h3>
                    <p className="text-sm whitespace-pre-wrap" dir="auto">
                        {source.conditions}
                    </p>
                </div>
            )}
        </section>
    );
}
