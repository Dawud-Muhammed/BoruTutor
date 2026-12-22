import { card } from '@/components/agreements/summary';
import { Timestamp } from '@/components/shared/timestamp';
import { useLanguage } from '@/hooks/use-language';
import { Badge, When } from './appointment';
import { Confirmation } from './decision';
import { Comparison } from './proposal';
import type { Change, Controls, Detail } from './types';

const changeStates = {
    accepted: 'agAgreed',
    declined: 'familyDeclined',
    withdrawn: 'ofWithdrawn',
    cancelled: 'cancelled',
    conflict: 'unavailable',
    pending: 'bkPending',
} as const;
const operations = {
    accept: 'bkAccept',
    decline: 'bkDecline',
    withdraw: 'ofWithdraw',
} as const;
const proposed = (change: Change) => ({
    startsAt: change.proposedStart,
    endsAt: change.proposedEnd,
});

export function Pending({
    change,
    data,
    controls,
}: {
    change: Change;
    data: Detail;
    controls: Controls;
}) {
    const { t } = useLanguage();
    const options =
        data.role === change.proposer
            ? (['withdraw'] as const)
            : (['accept', 'decline'] as const);
    return (
        <div
            className="space-y-3 rounded-xl border bg-secondary/30 p-[min(3vw,1rem)]"
            data-test="booking-comparison"
        >
            <Badge status="pending" />
            <p>
                {t('bkProposer')} ·{' '}
                <bdi className="font-semibold">
                    {data[change.proposer] ??
                        t(
                            change.proposer === 'tutor'
                                ? 'tutor'
                                : 'familyCustomer',
                        )}
                </bdi>
            </p>
            <Comparison before={change} after={proposed(change)} />
            {change.reason && <p dir="auto">{change.reason}</p>}
            {change.available != null && (
                <p className="font-semibold">
                    {t(change.available ? 'available' : 'unavailable')}
                </p>
            )}
            <p className="text-sm">{t('bkKeep')}</p>
            {data.canManage && (
                <div className="flex flex-wrap items-center gap-2">
                    {options.map((op) => (
                        <Confirmation
                            id={op}
                            key={op}
                            label={t(operations[op])}
                            hint={t('bkKeep')}
                            primary={op === 'accept'}
                            disabled={controls.busy}
                            onConfirm={() =>
                                controls.save({
                                    operation: op,
                                    change: change.id,
                                })
                            }
                        >
                            <p>
                                {data.title} · {data.timezone}
                            </p>
                            <Comparison
                                before={change}
                                after={proposed(change)}
                            />
                        </Confirmation>
                    ))}
                </div>
            )}
        </div>
    );
}
export function History({ data }: { data: Detail }) {
    const { t, format } = useLanguage();
    const changes = data.changes?.filter((c) => c.status !== 'pending');
    if (
        !changes?.length &&
        !data.attempts?.length &&
        !data.cancellations?.length
    )
        return null;
    return (
        <section className={card + ' space-y-3'} data-test="booking-history">
            <h2 className="workspace-heading">{t('bkHistory')}</h2>
            {data.cancellations?.map((item, i) => (
                <div key={i} className="space-y-1 border-t pt-3">
                    <h3 className="font-semibold">
                        {t(item.review ? 'bkReviewState' : 'cancelled')}
                        {item.session != null &&
                            ' · ' +
                                t('agLesson', {
                                    number: format.number(item.session + 1),
                                })}
                    </h3>
                    <Timestamp value={item.createdAt} />
                    {item.reason && (
                        <p dir="auto" className="text-sm">
                            {item.reason}
                        </p>
                    )}
                </div>
            ))}
            {changes?.map((c) => (
                <div key={c.id} className="space-y-1 border-t pt-3">
                    <h3 className="font-semibold">
                        {t(changeStates[c.status])} ·{' '}
                        {t('agLesson', {
                            number: format.number(c.session + 1),
                        })}
                    </h3>
                    <p className="text-sm">
                        {t('bkProposer')} ·{' '}
                        {t(c.proposer === 'tutor' ? 'tutor' : 'familyCustomer')}{' '}
                        · <Timestamp value={c.createdAt} />
                    </p>
                    <div className="mt-2 flex flex-wrap items-center gap-3 text-sm">
                        <div>
                            {t('agBefore')}
                            <When slot={c} />
                        </div>
                        <div>
                            {t('agAfter')}
                            <When slot={proposed(c)} />
                        </div>
                    </div>
                </div>
            ))}
            {data.attempts?.map((attempt, i) => (
                <div
                    key={i}
                    className="flex flex-wrap items-center justify-between gap-2 border-t pt-3 text-sm"
                >
                    <Timestamp value={attempt.createdAt} />
                    <Badge status={attempt.status} />
                </div>
            ))}
        </section>
    );
}
