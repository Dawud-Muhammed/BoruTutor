import { Timestamp } from '@/components/shared/timestamp';
import { roundingLabels } from '@/components/workspace/commission-breakdown';
import type { Policy } from '@/components/workspace/commission-breakdown';
import Calculator from '@/components/workspace/commission-calculator';
import { Frame, Pagination, Table } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { Page } from '@/types/workspace';

export default function Commission({
    activePolicy,
    history,
}: {
    activePolicy: Policy | null;
    history: Page<Policy>;
}) {
    const { t, format } = useLanguage();
    const version = activePolicy?.id ?? 0;
    const terms = (policy: Policy) => (
        <>
            <bdi>{format.percent(policy.rateBps / 10000)}</bdi>
            {' · '}
            {t(roundingLabels[policy.rounding])}
        </>
    );

    return (
        <Frame title={t('commission')} hint={t('feeHint')}>
            <div
                data-test="fee-active"
                data-version={version}
                className="workspace-surface flex flex-wrap items-center gap-x-5 gap-y-2 p-[var(--surface-gap)]"
            >
                {activePolicy ? (
                    <>
                        <strong className="text-link">
                            {t('active')} · {t('revision')}{' '}
                            {format.number(version)}
                        </strong>
                        <span>{terms(activePolicy)}</span>
                        <span className="text-sm text-muted-foreground sm:ms-auto">
                            <Timestamp value={activePolicy.publishedAt} />
                        </span>
                    </>
                ) : (
                    <strong>{t('feeUnavailable')}</strong>
                )}
            </div>
            <Calculator
                key={version}
                version={version}
                policies={history.data}
            />
            {history.data.length > 0 && (
                <section className="space-y-4">
                    <h2 className="workspace-heading">{t('feeHistory')}</h2>
                    <Table
                        rows={history.data}
                        caption={t('feeHistory')}
                        columns={[
                            {
                                title: t('revision'),
                                cell: (policy) => (
                                    <strong>
                                        {format.number(policy.id)}
                                        {policy.id === version &&
                                            ' · ' + t('active')}
                                    </strong>
                                ),
                            },
                            { title: t('feeRate'), cell: terms },
                            {
                                title: t('feeEffective'),
                                cell: (policy) => (
                                    <Timestamp value={policy.publishedAt} />
                                ),
                            },
                            {
                                title: t('actor'),
                                cell: (policy) => (
                                    <>
                                        {t('owner')} #{policy.publisher}
                                    </>
                                ),
                            },
                            {
                                title: t('reason'),
                                cell: (policy) => t(policy.reason),
                            },
                        ]}
                    />
                    <Pagination items={history} />
                </section>
            )}
        </Frame>
    );
}
