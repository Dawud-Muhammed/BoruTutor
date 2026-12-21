import { Link } from '@inertiajs/react';
import { LockKeyhole } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import { create } from '@/routes/requests';
import { show } from '@/routes/work';
import { states } from './terms';
import type { EditorProps } from './terms';

export function RequestStatus({
    record,
    target,
}: Pick<EditorProps, 'record' | 'target'>) {
    const { t, format } = useLanguage();
    if (!record && !target) return null;
    const newRequest = target
        ? create.url({ query: { tutor: target.id } })
        : create.url();
    return (
        <div className="flex min-w-0 flex-wrap items-center gap-3 text-sm font-semibold wrap-anywhere">
            {(target || record?.private) && (
                <span className="flex items-center gap-2">
                    <LockKeyhole aria-hidden className="size-4 shrink-0" />
                    {t('rqPrivate')} ·{' '}
                    <bdi>{target?.name ?? t('ofUnavailable')}</bdi>
                </span>
            )}
            {record && (
                <p>
                    {t(states[record.status])} · {t('rqRevision')}{' '}
                    {format.number(record.revision)}
                </p>
            )}
            {record?.endedProposal && (
                <>
                    <p>
                        {t('workProposal')} ·{' '}
                        {t(
                            record.endedProposal === 'declined'
                                ? 'familyDeclined'
                                : 'ofWithdrawn',
                        )}
                    </p>
                    <Button asChild>
                        <Link data-test="rq-new-after-offer" href={newRequest}>
                            {t('rqCreate')}
                        </Link>
                    </Button>
                </>
            )}
            {record?.status === 'open' && !record.private && (
                <Link className="action-link" href={show.url(record.id)}>
                    {t('workView')}
                </Link>
            )}
        </div>
    );
}

type Outcome = 'closed' | 'withdrawn';
export function EndRequest({
    open,
    busy,
    onConfirm,
}: {
    open: boolean;
    busy: boolean;
    onConfirm: (status: Outcome) => void;
}) {
    const { t } = useLanguage();
    const [pending, setPending] = useState<Outcome | null>(null);
    if (pending) {
        return (
            <div className="flex flex-wrap items-center gap-3">
                <div className="space-y-3 rounded-xl border bg-card p-4">
                    <p role="alert">{t('rqConfirmClose')}</p>
                    <div className="flex flex-wrap gap-3">
                        <Button
                            disabled={busy}
                            type="button"
                            variant="outline"
                            onClick={() => setPending(null)}
                        >
                            {t('cancel')}
                        </Button>
                        <Button
                            disabled={busy}
                            type="button"
                            variant="destructive"
                            onClick={() => onConfirm(pending)}
                        >
                            {t(pending === 'closed' ? 'rqClose' : 'rqWithdraw')}
                        </Button>
                    </div>
                </div>
            </div>
        );
    }
    return (
        <div className="flex flex-wrap items-center gap-3">
            {open && (
                <Button
                    type="button"
                    disabled={busy}
                    variant="outline"
                    onClick={() => setPending('closed')}
                >
                    {t('rqClose')}
                </Button>
            )}
            <Button
                type="button"
                disabled={busy}
                variant="ghost"
                onClick={() => setPending('withdrawn')}
            >
                {t('rqWithdraw')}
            </Button>
        </div>
    );
}
