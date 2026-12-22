import { MessageEntry } from '@/components/messages/entry';
import { BadgeCheck } from 'lucide-react';
import { useState } from 'react';
import { TutorDetails } from '@/components/discovery/compare-card';
import { ProfileLink } from '@/components/discovery/profile-link';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogDescription,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Status } from '@/components/workspace/presentation';
import { useInitials } from '@/hooks/use-initials';
import { useLanguage } from '@/hooks/use-language';
import type { TutorSummary } from '@/types/discovery';
import { OfferEditor } from './editor';
import { History, NeedSummary, Quote } from './terms';
import type { Proposal } from './types';
import type { Controls } from './use-desk';

const statuses = {
    active: 'active',
    declined: 'familyDeclined',
    withdrawn: 'ofWithdrawn',
    closed: 'ofClosed',
    selected: 'ofChosen',
} as const;
type Props = { controls: Controls; proposal: Proposal };

function Tutor({ profile }: { profile: TutorSummary }) {
    const { t } = useLanguage();
    const initials = useInitials();
    return (
        <div className="flex min-w-0 flex-wrap items-start gap-3">
            <Avatar className="size-14 rounded-xl">
                <AvatarImage src={profile.portrait ?? undefined} alt="" />
                <AvatarFallback>
                    {initials(profile.display_name)}
                </AvatarFallback>
            </Avatar>
            <div className="min-w-0 flex-1 basis-40">
                <h3 className="font-semibold">
                    <bdi>{profile.display_name}</bdi>
                </h3>
                <p className="text-sm font-semibold text-link">
                    <BadgeCheck aria-hidden className="inline size-5" />{' '}
                    {t('siteVerified')}
                </p>
                <ProfileLink
                    className="action-link inline-flex min-h-11 items-center text-sm"
                    publicId={profile.publicId}
                >
                    {t('siteProfile')}
                </ProfileLink>
            </div>
        </div>
    );
}

function Selection({ controls: c, proposal: p }: Props) {
    const { t, format } = useLanguage();
    const [open, toggle] = useState(false);
    return (
        <Dialog open={open} onOpenChange={toggle}>
            <DialogTrigger asChild>
                <Button data-test="hire" disabled={c.busy}>
                    {t('ofSelect')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto p-3 wrap-anywhere sm:max-w-xl sm:p-5">
                <DialogTitle className="pr-12">{t('ofConfirm')}</DialogTitle>
                <DialogDescription>{t('ofClosing')}</DialogDescription>
                {p.profile && <Tutor profile={p.profile} />}
                <NeedSummary need={c.desk.request} />
                <p className="font-semibold">
                    {t('ofVersion')} {format.number(p.version)}
                </p>
                <Quote {...p.current} />
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" onClick={() => toggle(false)}>
                        {t('cancel')}
                    </Button>
                    <Button
                        disabled={c.busy}
                        data-test="hire-confirm"
                        onClick={() => {
                            toggle(false);
                            void c.submit({
                                operation: 'hire',
                                version: p.version,
                                proposal: p.id,
                                confirmed: true,
                            });
                        }}
                    >
                        {t('ofConfirm')}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}

export function ProposalCard({
    controls: c,
    proposal: p,
    compare,
    chosen,
}: Props & { compare: (id: number) => void; chosen: number[] }) {
    const { t, format } = useLanguage();
    const { desk: d, filters, busy, submit } = c;
    const active = p.status === 'active' && d.status === 'open';
    const current = active && !p.stale && p.available;
    const offered = current && p.current.side === 'tutor';
    const chosenHere = chosen.includes(p.id);
    function act(operation: string) {
        return submit({ operation, version: p.version, proposal: p.id });
    }
    return (
        <article
            data-test="proposal"
            data-id={p.id}
            className="min-w-0 space-y-3 rounded-xl border bg-card p-3 wrap-anywhere sm:p-4"
        >
            {p.profile && <Tutor profile={p.profile} />}
            <div className="flex flex-wrap gap-2">
                <Status value={statuses[p.status]} />
                {p.shortlisted && <Status value="rqShortlist" />}
                {p.stale && <Status value="ofStale" />}
                {!p.available && <Status value="ofUnavailable" />}
            </div>
            <p className="text-sm font-medium">
                {t(p.current.side === 'customer' ? 'ofCounter' : 'tutor')} ·{' '}
                {t('ofVersion')} {format.number(p.version)} · {t('ofRequest')}{' '}
                {format.number(p.current.revision)}
            </p>
            {current && !offered && <p className="text-sm">{t('ofReply')}</p>}
            <Quote {...p.current} />
            <MessageEntry source={p.messageContext} />
            {d.customer && active && !filters.compare && (
                <label className="flex min-h-11 items-center gap-2 font-medium">
                    <input
                        type="checkbox"
                        className="size-5"
                        data-test="proposal-compare"
                        checked={chosenHere}
                        disabled={busy || (!chosenHere && chosen.length >= 3)}
                        onChange={() => compare(p.id)}
                    />
                    {t('comparePick')}
                    <span className="sr-only">{p.profile?.display_name}</span>
                </label>
            )}
            {active && (
                <div className="flex flex-wrap gap-2">
                    {d.customer && offered && (
                        <Selection controls={c} proposal={p} />
                    )}
                    {d.customer && (current || p.shortlisted) && (
                        <Button
                            variant="outline"
                            data-test={p.shortlisted ? 'unlist' : 'shortlist'}
                            disabled={busy}
                            onClick={() =>
                                act(p.shortlisted ? 'unlist' : 'shortlist')
                            }
                        >
                            {t(p.shortlisted ? 'ofUnlist' : 'ofShortlist')}
                        </Button>
                    )}
                    {(d.customer ? offered : d.canOffer) && (
                        <OfferEditor controls={c} proposal={p} />
                    )}
                    <Button
                        variant="outline"
                        data-test={d.customer ? 'decline' : 'withdraw'}
                        disabled={busy}
                        onClick={() => act(d.customer ? 'decline' : 'withdraw')}
                    >
                        {t(d.customer ? 'ofDecline' : 'ofWithdraw')}
                    </Button>
                </div>
            )}
            {p.profile && (
                <details open={!!filters.compare}>
                    <summary className="cursor-pointer py-2 font-semibold text-link">
                        {t('prTutor')}
                    </summary>
                    <TutorDetails tutor={p.profile} />
                </details>
            )}
            <History offers={p.history} />
        </article>
    );
}
