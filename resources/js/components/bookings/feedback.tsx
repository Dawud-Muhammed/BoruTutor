import { useEffect, useRef } from 'react';
import type { Fault } from '@/components/agreements/transport';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import type { LabelKey } from '@/types/workspace';
import type { Decision } from './types';

export type Notice = (Fault & { targets?: Record<string, string> }) | 'saved';

// Multiple lessons can have open forms. Point each error at the submitted one.
export function bookingFault(decision: Decision, fault: Fault): Notice {
    if (decision.operation === 'propose') {
        return {
            ...fault,
            targets: {
                date: 'booking-date-' + decision.session + '-day',
                time: 'booking-time-' + decision.session,
                reason: 'booking-reason-' + decision.session,
            },
        };
    }
    if (decision.operation === 'cancel') {
        const suffix = decision.session == null ? '' : '-' + decision.session;
        return { ...fault, targets: { reason: 'booking-cancel' + suffix } };
    }
    return fault;
}

export function denied(fault?: Fault) {
    return (
        fault &&
        ['workUnavailable', 'expired', 'confirmHint'].includes(fault.error)
    );
}
export function Feedback({
    notice,
    refresh,
}: {
    notice?: Notice;
    refresh: () => void;
}) {
    const { t } = useLanguage();
    const feedback = useRef<HTMLDivElement>(null);
    useEffect(() => {
        if (notice) feedback.current?.focus();
    }, [notice]);
    if (!notice) return null;
    if (notice === 'saved')
        return (
            <div
                ref={feedback}
                role="status"
                tabIndex={-1}
                className="font-semibold text-success"
                data-test="booking-saved"
            >
                {t('vSaved')}
            </div>
        );
    const key = notice.error;
    const error: LabelKey =
        key === 'offline'
            ? 'bkOffline'
            : key === 'agConflict'
              ? 'bkStale'
              : key;
    const conflict = [
        'bkConflict',
        'bkChangeConflict',
        'bkUnavailable',
    ].includes(notice.fields?.form ?? error);
    return (
        <div
            ref={feedback}
            role="alert"
            tabIndex={-1}
            data-test={conflict ? 'booking-conflict' : 'booking-error'}
            className="flex flex-wrap items-center justify-between gap-2 rounded-xl border bg-card p-4"
        >
            <div className="font-semibold text-destructive-foreground">
                {!notice.fields?.form && <p>{t(error)}</p>}
                {Object.entries(notice.fields ?? {}).map(([field, label]) => {
                    const target = notice.targets?.[field];
                    return target ? (
                        <a
                            className="block py-1 underline"
                            key={field}
                            href={'#' + target}
                        >
                            {t(label)}
                        </a>
                    ) : (
                        <p key={field}>{t(label)}</p>
                    );
                })}
            </div>
            <Button
                type="button"
                variant="outline"
                onClick={() =>
                    denied(notice) ? window.location.reload() : refresh()
                }
            >
                {t('bkRefresh')}
            </Button>
        </div>
    );
}
