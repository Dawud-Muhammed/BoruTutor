import owner from '@/routes/owner';
import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { Timestamp } from '@/components/shared/timestamp';
import { Status, Table } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import type { AuditEvent, Changes, LabelKey } from '@/types/workspace';

function numeric(
    value: LabelKey | number | `${number}`,
): value is number | `${number}` {
    return /^\d+$/.test(String(value));
}

function Snapshot({ title, changes }: { title: string; changes: Changes }) {
    const { t } = useLanguage();
    if (!Object.keys(changes).length) return null;
    return (
        <div className="mt-3 space-y-2 border-s-2 border-link ps-2">
            <strong>{title}</strong>
            <dl className="space-y-2">
                {(Object.keys(changes) as LabelKey[]).map((field) => (
                    <div key={field}>
                        <dt className="text-muted-foreground">{t(field)}</dt>
                        <dd>
                            {changes[field]
                                ?.map((value) =>
                                    numeric(value) ? '#' + value : t(value),
                                )
                                .join(', ') || t('none')}
                        </dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}

export default function History({
    events,
    all = false,
}: {
    events: AuditEvent[];
    all?: boolean;
}) {
    const { t } = useLanguage();
    return (
        <div className="space-y-3">
            {!all && (
                <h2 className="workspace-heading">
                    <Link
                        className="inline-flex min-h-11 items-center gap-2 hover:underline"
                        href={owner.audit()}
                    >
                        {t('audit')}{' '}
                        <ArrowRight className="size-4 shrink-0 text-link" />
                    </Link>
                </h2>
            )}
            <Table
                rows={events}
                caption={t('audit')}
                columns={[
                    {
                        title: t('operation'),
                        cell: (event) => (
                            <div className="space-y-1">
                                <div
                                    className="font-semibold"
                                    data-event={event.action}
                                >
                                    {t(event.action)}
                                </div>
                                <div className="text-muted-foreground">
                                    <Timestamp value={event.time} />
                                </div>
                            </div>
                        ),
                    },
                    {
                        title: t('actor'),
                        cell: (event) => (
                            <>
                                {t(event.actor)}{' '}
                                {event.actorId && '#' + event.actorId}
                            </>
                        ),
                    },
                    {
                        title: t('target'),
                        cell: (event) => (
                            <>
                                {t(event.target)}{' '}
                                {event.reference && '#' + event.reference}
                            </>
                        ),
                    },
                    {
                        title: t('outcome'),
                        cell: (event) => <Status value={event.outcome} />,
                    },
                    {
                        title: t('details'),
                        cell: (event) => (
                            <details>
                                <summary className="action-link min-h-11 cursor-pointer">
                                    {t('details')} #{event.id}
                                </summary>
                                <div>
                                    {t('reason')} ·{' '}
                                    {event.reason ? t(event.reason) : t('none')}
                                </div>
                                <Snapshot
                                    title={t('before')}
                                    changes={event.before}
                                />
                                <Snapshot
                                    title={t('after')}
                                    changes={event.after}
                                />
                            </details>
                        ),
                    },
                ]}
            />
        </div>
    );
}
