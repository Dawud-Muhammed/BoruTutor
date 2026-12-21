import { show as agreement } from '@/routes/agreements';
import { Link } from '@inertiajs/react';
import { ArrowRight, LockKeyhole, Plus } from 'lucide-react';
import { Section } from '@/components/profiles/fields';
import { kinds, states } from '@/components/requests/terms';
import type { Kind, Status, Target } from '@/components/requests/terms';
import { Button } from '@/components/ui/button';
import { Frame, Pagination } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { index as offers, invite } from '@/routes/offers';
import { tutor } from '@/routes/profile';
import { create, index, show } from '@/routes/requests';
import { work } from '@/routes/site';
import { saved } from '@/routes/work';
import type { Page } from '@/types/workspace';

type Row = { id: string; status: Status; title: string | null; kind: Kind };
type Owned = Row & {
    revision: number;
    private: boolean;
    shortlist: number;
    proposals: number;
    invites: number;
};
const proposal = {
    active: 'prSubmitted',
    withdrawn: 'rqWithdrawn',
    declined: 'familyDeclined',
    selected: 'rqHired',
    closed: 'rqClosed',
} as const;
type Incoming = Row & {
    proposal: keyof typeof proposal | null;
    invitation: keyof typeof invitations | null;
    stale: boolean;
    counter: boolean;
    revision: number | null;
};
type Props = {
    target: Target;
    summary: Partial<Record<Status, number>>;
    verified: boolean;
    requests: Page<Owned>;
    incoming: Page<Incoming> | null;
};

function Customer({ row, target }: { row: Owned; target: Target }) {
    const { t, format } = useLanguage();
    return (
        <li className="flex flex-wrap items-center justify-between gap-4 py-5 first:pt-0 last:pb-0">
            <div className="min-w-0 flex-1 basis-56 space-y-1 wrap-anywhere">
                <p className="flex flex-wrap items-center gap-2 text-sm font-semibold text-link">
                    {row.private && (
                        <>
                            <LockKeyhole aria-hidden className="size-4" />
                            {t('rqPrivate')} ·{' '}
                        </>
                    )}
                    {t(states[row.status])} · {t(kinds[row.kind])}
                </p>
                <h3 className="text-lg font-semibold">
                    <bdi>{row.title || t('prDraft')}</bdi>
                </h3>
                {row.status !== 'draft' && (
                    <p className="text-sm text-muted-foreground">
                        {row.proposals === 1
                            ? t('workProposal')
                            : t('workProposals', { count: row.proposals })}{' '}
                        · {t('rqInvites')} {format.number(row.invites)} ·{' '}
                        {t('rqShortlist')} {format.number(row.shortlist)}
                    </p>
                )}
            </div>
            {target ? (
                <Button asChild>
                    <Link
                        data-test={'rq-invite-' + row.id}
                        href={invite.url({
                            publicId: row.id,
                            publicIdTutor: target.id,
                        })}
                    >
                        {t('rqInvite')}
                    </Link>
                </Button>
            ) : (
                <div className="flex flex-wrap items-center gap-3">
                    <Button variant="outline" asChild>
                        <Link href={show.url(row.id)}>
                            {t(row.status === 'draft' ? 'rqEdit' : 'workMine')}
                        </Link>
                    </Button>
                    {row.status === 'hired' && (
                        <Link
                            className="action-link"
                            href={agreement.url(row.id)}
                        >
                            {t('agOpen')}
                        </Link>
                    )}
                    {row.status !== 'draft' && row.status !== 'withdrawn' && (
                        <Button asChild>
                            <Link href={offers.url(row.id)}>
                                {t('rqOffers')}
                                <ArrowRight aria-hidden />
                            </Link>
                        </Button>
                    )}
                </div>
            )}
        </li>
    );
}

const invitations = {
    accepted: 'sgAccepted',
    pending: 'sgPending',
    declined: 'sgDeclined',
    cancelled: 'sgCancelled',
    closed: 'rqClosed',
    superseded: 'ofStale',
} as const;

function Tutor({ row }: { row: Incoming }) {
    const { t, format } = useLanguage();
    const label = row.proposal
        ? proposal[row.proposal]
        : invitations[row.invitation ?? 'pending'];
    return (
        <li className="flex flex-wrap items-center justify-between gap-4 py-5 first:pt-0 last:pb-0">
            <div className="min-w-0 flex-1 basis-56 space-y-1 wrap-anywhere">
                <p className="text-sm font-semibold text-link">
                    {t(row.proposal ? 'ofTitle' : 'rqInvites')} ·{' '}
                    {t(
                        row.stale
                            ? 'ofStale'
                            : row.counter
                              ? 'rqCounter'
                              : label,
                    )}
                </p>
                <h3 className="text-lg font-semibold">
                    <bdi>{row.title}</bdi>
                </h3>
                <p className="text-sm text-muted-foreground">
                    {t(states[row.status])}
                    {row.revision && (
                        <>
                            {' '}
                            · {t('ofVersion')} {format.number(row.revision)}
                        </>
                    )}
                </p>
            </div>
            {row.status === 'hired' && (
                <Link className="action-link" href={agreement.url(row.id)}>
                    {t('agOpen')}
                </Link>
            )}
            <Button asChild variant="outline">
                <Link href={offers.url(row.id)}>
                    {t(row.proposal ? 'workManage' : 'workView')}
                    <ArrowRight aria-hidden />
                </Link>
            </Button>
        </li>
    );
}

export default function Requests({
    target,
    requests,
    incoming,
    summary,
    verified,
}: Props) {
    const { t, format } = useLanguage();
    const page = (inbox: number) =>
        index.url({ query: { page: requests.page, inbox } });
    return (
        <Frame
            title={t(target ? 'rqInvite' : 'rqTitle')}
            hint={target?.name}
            tools={
                <Button asChild>
                    <Link href={create.url()} data-test="rq-create">
                        <Plus aria-hidden />
                        {t('rqCreate')}
                    </Link>
                </Button>
            }
        >
            <Section id="rq-mine" title={t('rqMine')}>
                {requests.total > 0 && (
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(summary).map(([state, count]) => (
                            <span
                                className="rounded-lg bg-muted px-3 py-2 text-sm"
                                key={state}
                            >
                                {t(states[state as Status])}{' '}
                                <strong>{format.number(count)}</strong>
                            </span>
                        ))}
                    </div>
                )}
                <ul className="divide-y">
                    {requests.data.map((row) => (
                        <Customer key={row.id} row={row} target={target} />
                    ))}
                </ul>
                {!requests.data.length && <p>{t('rqEmpty')}</p>}
                {requests.last > 1 && <Pagination items={requests} />}
            </Section>
            {incoming && (
                <Section id="rq-tutor" title={t('rqInbox')}>
                    <div className="flex flex-wrap gap-3">
                        <Button asChild variant="secondary">
                            <Link href={work.url()}>{t('jobsFind')}</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={saved.url()}>{t('jobsSaved')}</Link>
                        </Button>
                    </div>
                    {!verified && (
                        <p className="text-sm text-muted-foreground">
                            {t('workEligibility')}{' '}
                            <Link className="action-link" href={tutor.url()}>
                                {t('prTutor')}
                            </Link>
                        </p>
                    )}
                    <ul className="divide-y">
                        {incoming.data.map((row) => (
                            <Tutor key={row.id} row={row} />
                        ))}
                    </ul>
                    {!incoming.data.length && <p>{t('rqEmpty')}</p>}
                    {incoming.last > 1 && (
                        <nav
                            className="flex flex-wrap items-center gap-3"
                            aria-label={t('rqInbox')}
                        >
                            {incoming.page > 1 && (
                                <Link
                                    className="action-link"
                                    href={page(incoming.page - 1)}
                                >
                                    {t('previous')}
                                </Link>
                            )}
                            <span aria-current="page">
                                {format.number(incoming.page)} /{' '}
                                {format.number(incoming.last)}
                            </span>
                            {incoming.page < incoming.last && (
                                <Link
                                    className="action-link"
                                    href={page(incoming.page + 1)}
                                >
                                    {t('next')}
                                </Link>
                            )}
                        </nav>
                    )}
                </Section>
            )}
        </Frame>
    );
}
