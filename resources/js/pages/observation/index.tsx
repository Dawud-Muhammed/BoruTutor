import { usePage } from '@inertiajs/react';
import { Eye, ShieldCheck, ShieldOff } from 'lucide-react';
import { useEffect, useId, useRef } from 'react';
import InputError from '@/components/input-error';
import ConfirmAction from '@/components/participation/confirm-action';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Empty, Frame, Pagination } from '@/components/workspace/presentation';
import { useInitials } from '@/hooks/use-initials';
import { useLanguage } from '@/hooks/use-language';
import { request, respond } from '@/routes/observation';
import type { Page } from '@/types/workspace';

const kinds = {
    individual: 'observationIndividual',
    family: 'observationFamily',
    group: 'observationGroup',
} as const;

const states = {
    available: 'observationAvailable',
    pending: 'observationPending',
    approved: 'observationApproved',
    declined: 'observationDeclined',
    withdrawn: 'observationWithdrawn',
    cancelled: 'observationCancelled',
} as const;

const choices = {
    accepted: 'observationAccepted',
    declined: 'observationRefused',
    withdrawn: 'observationRevoked',
} as const;

const actions = {
    request: ['observationRequest', 'observationRequestHint'],
    cancel: ['observationCancel', 'observationCancelHint'],
    accept: ['observationAccept', 'observationAcceptHint'],
    decline: ['observationDecline', 'observationDeclineHint'],
    withdraw: ['observationWithdraw', 'observationWithdrawHint'],
} as const;

type Card = {
    kind: keyof typeof kinds;
    revision: number;
    requestId: number | null;
    observer: string;
    role: 'observer' | 'host' | 'learner';
    state: keyof typeof states;
    decision: keyof typeof choices | null;
    operations: (keyof typeof actions)[];
};

function ObservationCard({ card }: { card: Card }) {
    const { t, format } = useLanguage();
    const initials = useInitials();
    const heading = useId();
    const status = useRef<HTMLSpanElement>(null);
    const signature = card.state + '/' + card.decision;
    const previous = useRef(signature);
    useEffect(() => {
        if (previous.current === signature) return;
        previous.current = signature;
        // The trigger is removed after a decision. Focus the updated state.
        const frame = requestAnimationFrame(() => status.current?.focus());
        return () => cancelAnimationFrame(frame);
    }, [signature]);
    const context = t(kinds[card.kind]) + ' · ' + format.number(card.revision);
    const blocked = card.state === 'declined' || card.state === 'withdrawn';
    const Icon = blocked
        ? ShieldOff
        : card.state === 'approved'
          ? ShieldCheck
          : Eye;

    return (
        <article
            data-test="observation-card"
            data-state={card.state}
            data-revision={card.revision}
            data-kind={card.kind}
            aria-labelledby={heading}
            className="flex min-w-0 flex-col gap-4 rounded-xl border bg-card p-4 [overflow-wrap:anywhere] shadow-xs sm:p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id={heading} className="text-lg font-semibold">
                    {context}
                </h2>
                <span
                    ref={status}
                    tabIndex={-1}
                    role="status"
                    className="inline-flex items-center gap-2 rounded-lg bg-muted px-3 py-2 text-sm font-semibold"
                >
                    <Icon aria-hidden className="size-4 shrink-0" />
                    {t(states[card.state])}
                </span>
            </div>
            <div className="flex items-center gap-3">
                <Avatar aria-hidden className="size-11 shrink-0">
                    <AvatarFallback className="bg-destructive/10 font-semibold text-destructive-foreground">
                        {initials(card.observer)}
                    </AvatarFallback>
                </Avatar>
                <div>
                    <p className="text-sm text-muted-foreground">
                        {t('observationObserver')}
                    </p>
                    <bdi className="font-semibold">{card.observer}</bdi>
                </div>
            </div>
            <p>{t('observationPurpose')}</p>
            {card.decision && (
                <p className="font-medium">{t(choices[card.decision])}</p>
            )}
            {card.operations.includes('withdraw') && (
                <p className="text-sm text-muted-foreground">
                    {t('observationWithdrawHint')}
                </p>
            )}
            {blocked && card.role === 'host' && (
                <p className="rounded-lg border p-3 font-medium">
                    {t('observationHost')}
                </p>
            )}
            {blocked && card.role === 'learner' && (
                <p
                    data-test="observation-retained"
                    className="rounded-lg border p-3 font-medium"
                >
                    {t('observationRetained')}
                </p>
            )}
            {card.operations.length > 0 && (
                <div className="mt-auto flex flex-wrap gap-3 border-t pt-4">
                    {card.operations.map((action) => {
                        const [label, hint] = actions[action];
                        if (action !== 'request' && card.requestId === null)
                            return null;
                        return (
                            <ConfirmAction
                                key={action}
                                title={t(label)}
                                hint={t(hint)}
                                url={
                                    card.requestId === null
                                        ? request.url(card.revision)
                                        : respond.url(card.requestId)
                                }
                                payload={
                                    action === 'request'
                                        ? {}
                                        : { operation: action }
                                }
                                test={'observation-' + action}
                                confirmTest="observation-confirm"
                                danger={
                                    action === 'cancel' || action === 'withdraw'
                                }
                            >
                                <p className="rounded-lg bg-muted p-3 font-medium [overflow-wrap:anywhere]">
                                    {context} · <bdi>{card.observer}</bdi>
                                </p>
                            </ConfirmAction>
                        );
                    })}
                </div>
            )}
        </article>
    );
}

type Unavailable = { state: 'unavailable' } & (
    | { requestId: number; revision: number }
    | { requestId?: never; revision?: never }
);

function UnavailableCard({ card }: { card: Unavailable }) {
    const { t, format } = useLanguage();
    if (card.requestId === undefined)
        return <Empty message={t('unavailable')} />;
    const reference =
        t('revision') +
        ' ' +
        format.number(card.revision) +
        ' · #' +
        format.number(card.requestId);
    return (
        <article
            data-test="observation-withdrawal-only"
            className="min-w-0 space-y-3 rounded-xl border bg-card p-4 [overflow-wrap:anywhere] sm:p-6"
        >
            <h2 className="text-lg font-semibold">{reference}</h2>
            <p>
                {t('observationTitle')} · {t('unavailable')}
            </p>
            <p>{t('observationAccepted')}</p>
            <ConfirmAction
                title={t('observationWithdraw')}
                hint={t('observationWithdrawHint')}
                test="observation-withdraw"
                confirmTest="observation-confirm"
                danger
                url={respond.url(card.requestId)}
                payload={{ operation: 'withdraw' }}
            >
                <p>{reference}</p>
            </ConfirmAction>
        </article>
    );
}

export default function Observations({
    observations,
}: {
    observations: Page<Card | Unavailable>;
}) {
    const { errors } = usePage().props;
    const { t } = useLanguage();

    return (
        <Frame title={t('observationTitle')} hint={t('observationHint')}>
            <InputError field="form" message={errors.form} />
            {observations.data.length === 0 && (
                <Empty message={t('observationEmpty')} />
            )}
            <div className="grid gap-5 xl:grid-cols-2">
                {observations.data.map((card, index) =>
                    card.state === 'unavailable' ? (
                        <UnavailableCard
                            key={
                                card.requestId
                                    ? 'withdraw-' + card.requestId
                                    : index
                            }
                            card={card}
                        />
                    ) : (
                        <ObservationCard
                            key={
                                card.role === 'observer'
                                    ? 'own-' + card.revision
                                    : 'request-' + card.requestId
                            }
                            card={card}
                        />
                    ),
                )}
            </div>
            {observations.last > 1 && <Pagination items={observations} />}
        </Frame>
    );
}
