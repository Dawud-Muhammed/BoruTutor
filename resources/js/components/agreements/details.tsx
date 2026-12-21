import { Link } from '@inertiajs/react';
import { BookOpen } from 'lucide-react';
import { units } from '@/components/profiles/lessons';
import { useLanguage } from '@/hooks/use-language';
import { index as offers } from '@/routes/offers';
import { payout } from '@/routes/tutor';
import { card, grid } from './summary';
import { kinds } from './types';
import type { Desk, Snapshot } from './types';

export function Participants({
    desk,
    publicId,
    parties,
}: {
    desk: Desk;
    publicId: string;
    parties: Desk['source'] | Snapshot;
}) {
    const { t, format } = useLanguage();
    const s = desk.source;
    return (
        <section className={card + ' space-y-3'} data-test="agreement-parties">
            <h2 className="workspace-heading flex items-center gap-2">
                <BookOpen className="size-5 shrink-0 text-link" aria-hidden />
                {t('rqNeed')} · {t(kinds[s.kind])}
            </h2>
            <dl className={grid}>
                {(
                    [
                        ['tutor', 'tutor'],
                        ['customer', 'familyCustomer'],
                        ['payer', 'familyPayer'],
                        ['approver', 'agApprover'],
                    ] as const
                ).map(([role, label]) => (
                    <div key={role}>
                        <dt className="text-sm text-muted-foreground">
                            {t(label)}
                        </dt>
                        <dd
                            className="font-bold"
                            data-test={'agreement-' + role}
                        >
                            <bdi>{parties[role]}</bdi>
                        </dd>
                    </div>
                ))}
            </dl>
            {s.kind === 'group' && (
                <p className="text-sm">{t('sgAuthority')}</p>
            )}
            <div className="border-t pt-3">
                <p className="font-medium">
                    {t(s.format)} · {t(s.language)} · {t(s.method)}
                    {s.area && ' · ' + t(s.area)}
                </p>
                <ul className="mt-1 space-y-1 text-sm">
                    {s.learners.map((l) => (
                        <li key={l.number} data-test="agreement-learner">
                            {s.learners.length > 1 && (
                                <strong>{format.number(l.number)}. </strong>
                            )}
                            {l.pairs
                                .map(
                                    (pair) =>
                                        t(pair.subject) + ' · ' + t(pair.grade),
                                )
                                .join(' / ')}
                        </li>
                    ))}
                </ul>
            </div>
            <details className="text-sm">
                <summary className="cursor-pointer font-semibold text-link">
                    {t('agSource')} · {t('ofVersion')}{' '}
                    {format.number(s.offerVersion)}
                </summary>
                <p className="mt-2">
                    {t('ofRequest')} {format.number(s.requestVersion)} ·{' '}
                    {t('agSource')} #{s.proposal}
                    {s.rosterVersion !== null && (
                        <>
                            {' '}
                            · {t('workLearners')} · {t('ofVersion')}{' '}
                            {format.number(s.rosterVersion)}
                        </>
                    )}
                </p>
                <p>
                    {t(units[s.unit])} · {s.amount} ETB ·{' '}
                    {t(s.per_person ? 'workEach' : 'ofFlat')} ·{' '}
                    {format.number(s.sessions)} ×{' '}
                    {t('workMinutes', { count: s.minutes })}
                </p>
                <p className="whitespace-pre-line">
                    {t('ofSchedule')} · <bdi>{s.schedule}</bdi>
                </p>
                <Link
                    className="action-link inline-flex min-h-11 items-center"
                    href={offers.url(publicId)}
                >
                    {t('workManage')}
                </Link>
            </details>
        </section>
    );
}

export function Missing({
    commercial,
    desk,
}: {
    commercial: Desk['commercial'];
    desk: Desk;
}) {
    const { t } = useLanguage();
    if (!commercial.missing.length) return null;
    return (
        <div className="space-y-2 rounded-lg border p-3 text-sm font-medium text-destructive-foreground">
            {commercial.missing.map((key) => (
                <p key={key}>{t(key)}</p>
            ))}
            {desk.side === 'tutor' &&
                !commercial.destination &&
                !desk.voluntary && (
                    <Link className="action-link" href={payout.url()}>
                        {t('comPayout')}
                    </Link>
                )}
        </div>
    );
}

export function Conditions({ commercial }: { commercial: Desk['commercial'] }) {
    const { t, format } = useLanguage();
    const { conditions, destination } = commercial;
    return (
        <section className={card + ' space-y-3'}>
            <h2 className="workspace-heading">
                {t('comConditions')}
                {conditions &&
                    ' · ' +
                        t('ofVersion') +
                        ' ' +
                        format.number(conditions.version)}
            </h2>
            <p className="text-sm">{t('comSafeguards')}</p>
            {conditions && (
                <p dir="auto" className="whitespace-pre-wrap">
                    {conditions.terms}
                </p>
            )}
            {destination && (
                <div className="space-y-1 border-t pt-3 text-sm">
                    <p className="font-semibold">
                        {t('comPayout')} · {t('ofVersion')}{' '}
                        {format.number(destination.version)} ·{' '}
                        <bdi data-test="agreement-wallet">
                            {destination.masked}
                        </bdi>
                    </p>
                    <p>{t('comUnverified')}</p>
                    <p>{t('feeRoute')}</p>
                </div>
            )}
        </section>
    );
}
