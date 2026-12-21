import { show as agreement } from '@/routes/agreements';
import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Pagination } from '@/components/discovery/pagination';
import { OfferEditor, inputClass } from '@/components/offers/editor';
import { Invitations } from '@/components/offers/invitations';
import { ProposalCard } from '@/components/offers/proposal';
import { NeedSummary } from '@/components/offers/terms';
import { useDesk } from '@/components/offers/use-desk';
import type { Controls } from '@/components/offers/use-desk';
import { Button } from '@/components/ui/button';
import { Empty, Frame, Status } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { index } from '@/routes/requests';

const statuses = {
    open: 'ofOpen',
    closed: 'ofClosed',
    withdrawn: 'ofWithdrawn',
    hired: 'ofChosen',
} as const;

function Proposals({
    controls: c,
    publicId,
}: {
    controls: Controls;
    publicId: string;
}) {
    const { t, format } = useLanguage();
    const { desk: d, filters, refresh, busy } = c;
    const [chosen, select] = useState<number[]>([]);
    const selected = d.winner;
    function compare(id: number) {
        select((prev) =>
            prev.includes(id)
                ? prev.filter((other) => other !== id)
                : [...prev, id],
        );
    }
    return (
        <>
            <div className="flex flex-wrap gap-2">
                <Status value={statuses[d.status]} />
                {d.direct && <Status value="rqPrivate" />}
            </div>
            {d.selected && (
                <section
                    className="rounded-xl border bg-card p-4 wrap-anywhere"
                    data-test="hire-outcome"
                >
                    <h2 className="text-lg font-bold">
                        {t('ofChosen')} ·{' '}
                        <bdi>{selected?.name ?? t('ofUnavailable')}</bdi>
                    </h2>
                    {selected && (
                        <p>
                            {t('ofVersion')} {format.number(selected.version)}
                        </p>
                    )}
                    <p>{t(d.agreed ? 'agAccepted' : 'ofPending')}</p>
                    <Button className="mt-3" asChild>
                        <Link href={agreement.url(publicId)}>
                            {t('agOpen')}
                        </Link>
                    </Button>
                </section>
            )}
            <NeedSummary need={d.request} />
            {!filters.compare && <Invitations controls={c} />}
            {d.canOffer && !d.items.length && <OfferEditor controls={c} />}
            <section className="min-w-0 space-y-4 wrap-anywhere">
                <h2 className="text-lg font-semibold">
                    {filters.compare
                        ? t('ofCompare')
                        : d.total === 1
                          ? t('workProposal')
                          : t('workProposals', {
                                count: d.total,
                            })}
                </h2>
                {d.customer &&
                    d.status === 'open' &&
                    (filters.compare ? (
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                variant="outline"
                                onClick={() => refresh({})}
                            >
                                {t('rqBack')}
                            </Button>
                            <p className="text-sm">{t('compareNote')}</p>
                        </div>
                    ) : (
                        <div className="flex flex-wrap items-end gap-3">
                            <label className="min-w-0 text-sm font-medium">
                                {t('findSort')}
                                <select
                                    className={inputClass}
                                    value={filters.sort ?? 'newest'}
                                    disabled={busy}
                                    onChange={(e) =>
                                        refresh({
                                            ...filters,
                                            page: 1,
                                            sort:
                                                e.target.value === 'oldest'
                                                    ? 'oldest'
                                                    : 'newest',
                                        })
                                    }
                                >
                                    <option value="newest">
                                        {t('workNewest')}
                                    </option>
                                    <option value="oldest">
                                        {t('workOldest')}
                                    </option>
                                </select>
                            </label>
                            <label className="flex min-h-11 items-center gap-2 text-sm font-medium">
                                <input
                                    type="checkbox"
                                    className="size-5"
                                    checked={!!filters.shortlist}
                                    disabled={busy}
                                    onChange={(e) =>
                                        refresh({
                                            ...filters,
                                            page: 1,
                                            shortlist: e.target.checked,
                                        })
                                    }
                                />
                                {t('ofOnly')}
                            </label>
                            <div className="min-w-0 text-sm">
                                <p>{t('compareLimit')}</p>
                                <Button
                                    data-test="compare-offers"
                                    disabled={busy || chosen.length < 2}
                                    onClick={() => refresh({ compare: chosen })}
                                >
                                    {t('ofCompare')} (
                                    {format.number(chosen.length)})
                                </Button>
                            </div>
                            {chosen.length > 0 && (
                                <Button
                                    variant="outline"
                                    onClick={() => select([])}
                                >
                                    {t('findClear')}
                                </Button>
                            )}
                        </div>
                    ))}
                {!d.items.length && <Empty message={t('ofEmpty')} />}
                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,19rem),1fr))] gap-4">
                    {d.items.map((proposal) => (
                        <ProposalCard
                            key={proposal.id + '-' + proposal.version}
                            controls={c}
                            proposal={proposal}
                            compare={compare}
                            chosen={chosen}
                        />
                    ))}
                </div>
                <Pagination
                    page={d.page}
                    last={d.last}
                    label={t('ofTitle')}
                    go={(page) => refresh({ ...filters, page })}
                />
            </section>
        </>
    );
}

type Props = { publicId: string; initialTutor: string | null };
export default function ProposalDesk(props: Props) {
    const { auth } = usePage().props;
    return (
        <DeskPage
            key={[auth.user?.id, props.publicId, props.initialTutor].join('-')}
            {...props}
        />
    );
}

function DeskPage({ publicId, initialTutor }: Props) {
    const { t } = useLanguage();
    const state = useDesk(publicId, initialTutor ?? undefined);
    const { desk, fault, saved, notice, generation } = state;
    return (
        <Frame
            title={t('ofTitle')}
            hint={t('ofPrivate')}
            parent={{ url: index.url(), name: t('rqTitle') }}
        >
            {fault ? (
                <div className="flex flex-wrap items-center gap-3 rounded-xl border bg-card p-3">
                    <p
                        className="font-medium text-destructive-foreground"
                        ref={notice}
                        role="alert"
                        tabIndex={-1}
                        data-test={
                            fault.error === 'ofConflict'
                                ? 'offer-conflict'
                                : 'offer-error'
                        }
                    >
                        {t(fault.error)}
                    </p>
                    {!fault.fields && (
                        <Button
                            variant="outline"
                            disabled={state.busy}
                            onClick={() => state.refresh({})}
                        >
                            {t('retry')}
                        </Button>
                    )}
                </div>
            ) : saved ? (
                <p role="status" ref={notice} tabIndex={-1}>
                    {t('vSaved')}
                </p>
            ) : !desk ? (
                <p role="status">{t('loading')}</p>
            ) : null}
            {desk && (
                <Proposals
                    controls={{ ...state, desk }}
                    publicId={publicId}
                    key={generation + '-' + desk.request.revision}
                />
            )}
        </Frame>
    );
}
