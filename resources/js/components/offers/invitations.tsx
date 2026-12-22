import { MessageEntry } from '@/components/messages/entry';
import { useState } from 'react';
import { Pagination } from '@/components/discovery/pagination';
import { ProfileLink } from '@/components/discovery/profile-link';
import { Timestamp } from '@/components/shared/timestamp';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogDescription,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Status } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { inputClass } from './editor';
import { NeedSummary } from './terms';
import type { Controls } from './use-desk';

const status = {
    pending: 'sgPending',
    accepted: 'sgAccepted',
    declined: 'sgDeclined',
    closed: 'ofClosed',
    superseded: 'prInvalidated',
    cancelled: 'sgCancelled',
} as const;

export function Invitations({ controls: c }: { controls: Controls }) {
    const { t, format } = useLanguage();
    const { desk: d, filters, refresh, submit, busy } = c;
    if (!d.canInvite && !d.invitations.items.length) return null;
    return (
        <section className="min-w-0 space-y-3 rounded-xl border bg-card p-3 wrap-anywhere sm:p-4">
            <h2 className="text-lg font-semibold">{t('ofInvites')}</h2>
            {d.canInvite && <Invite controls={c} />}
            {d.invitations.items.map((i) => {
                function answer(operation: string) {
                    return submit({ operation, invitation: i.id });
                }
                return (
                    <article
                        className="space-y-2 border-t pt-3"
                        key={i.id}
                        data-test="invitation"
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            {d.customer && (
                                <strong>
                                    <bdi>{i.name ?? t('ofUnavailable')}</bdi>
                                </strong>
                            )}
                            <Status value={status[i.status]} />
                            <span className="text-sm">
                                {t('ofRequest')} {format.number(i.revision)} ·{' '}
                                <Timestamp value={i.date} />
                            </span>
                        </div>
                        {i.note && (
                            <p className="whitespace-pre-wrap">
                                <bdi>{i.note}</bdi>
                            </p>
                        )}
                        <MessageEntry source={i.messageContext} />
                        {i.status === 'pending' && d.status === 'open' && (
                            <div className="flex flex-wrap gap-2">
                                {d.customer ? (
                                    <Button
                                        data-test="invite-cancel"
                                        disabled={busy}
                                        variant="outline"
                                        onClick={() => answer('cancel')}
                                    >
                                        {t('ofCancel')}
                                    </Button>
                                ) : (
                                    <>
                                        {d.profile ? (
                                            <Button
                                                data-test="invite-accept"
                                                disabled={busy}
                                                onClick={() => answer('accept')}
                                            >
                                                {t('ofAccept')}
                                            </Button>
                                        ) : (
                                            <p>{t('workEligibility')}</p>
                                        )}
                                        <Button
                                            data-test="invite-decline"
                                            disabled={busy}
                                            variant="outline"
                                            onClick={() =>
                                                answer('declineInvite')
                                            }
                                        >
                                            {t('sgDecline')}
                                        </Button>
                                    </>
                                )}
                            </div>
                        )}
                    </article>
                );
            })}
            <Pagination
                label={t('ofInvites')}
                {...d.invitations}
                go={(invitations) => refresh({ ...filters, invitations })}
            />
        </section>
    );
}
function Invite({ controls: c }: { controls: Controls }) {
    const { t } = useLanguage();
    const { desk, filters, refresh, submit, busy, fault } = c;
    const [search, query] = useState(filters.search ?? '');
    const [recipient, choose] = useState(filters.tutor ?? '');
    const [note, write] = useState('');
    const [open, toggle] = useState(false);
    const tutor = desk.eligible.find((profile) => profile.id === recipient);
    return (
        <div className="space-y-3 text-sm">
            <form
                className="flex flex-wrap items-end gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    choose('');
                    refresh({
                        ...filters,
                        tutor: undefined,
                        search: search.trim() || undefined,
                    });
                }}
            >
                <label className="min-w-0 flex-1 basis-48 font-medium">
                    {t('findTitle')}
                    <input
                        className={inputClass}
                        value={search}
                        maxLength={80}
                        type="search"
                        onChange={(e) => query(e.target.value)}
                    />
                </label>
                <Button variant="outline" disabled={busy}>
                    {t('search')}
                </Button>
            </form>
            {desk.eligible.length ? (
                <label className="block font-medium">
                    {t('ofInvite')}
                    <select
                        data-test="invite-picker"
                        className={inputClass}
                        value={recipient}
                        onChange={(e) => choose(e.target.value)}
                    >
                        <option value="">—</option>
                        {desk.eligible.map((profile) => (
                            <option key={profile.id} value={profile.id}>
                                {profile.name}
                            </option>
                        ))}
                    </select>
                </label>
            ) : (
                <p role="status">{t('findNoMatches')}</p>
            )}
            {tutor && (
                <>
                    <ProfileLink
                        className="action-link inline-flex min-h-11 items-center"
                        publicId={tutor.id}
                    >
                        {t('siteProfile')}
                    </ProfileLink>
                    <label className="block font-medium">
                        {t('ofNote')}
                        <textarea
                            className={inputClass}
                            name="note"
                            maxLength={300}
                            rows={2}
                            value={note}
                            onChange={(e) => write(e.target.value)}
                        />
                        {fault?.fields?.note && (
                            <span className="text-destructive-foreground">
                                {t(fault.fields.note)}
                            </span>
                        )}
                    </label>
                    <p>{t('rqPrivacy')}</p>
                    <Dialog open={open} onOpenChange={toggle}>
                        <DialogTrigger asChild>
                            <Button disabled={busy} data-test="invite-preview">
                                {t('sitePreview')}
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="max-h-[90dvh] overflow-y-auto p-3 wrap-anywhere sm:max-w-xl sm:p-5">
                            <DialogTitle className="pr-12">
                                {t('ofInvite')} · <bdi>{tutor.name}</bdi>
                            </DialogTitle>
                            <DialogDescription>
                                {t('ofPrivate')}
                            </DialogDescription>
                            <NeedSummary need={desk.request} />
                            {note && (
                                <p className="whitespace-pre-wrap">
                                    <bdi>{note}</bdi>
                                </p>
                            )}
                            <Button
                                data-test="invite-send"
                                disabled={busy}
                                onClick={() => {
                                    toggle(false);
                                    void submit({
                                        operation: 'invite',
                                        tutor: tutor.id,
                                        note: note.trim() || null,
                                    });
                                }}
                            >
                                {t('ofSent')}
                            </Button>
                        </DialogContent>
                    </Dialog>
                </>
            )}
        </div>
    );
}
