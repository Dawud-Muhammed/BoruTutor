import { useForm } from '@inertiajs/react';
import ConfirmAction from '@/components/participation/confirm-action';
import { Section } from '@/components/profiles/fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Empty, Status } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { decision, invite } from '@/routes/groups';
import type { Page } from '@/types/workspace';
import { GroupDetails, GroupPages, GroupTime, useGroupField } from './shared';
import type { Details, Invitation } from './shared';

export type Incoming = Invitation & {
    details: Details | null;
    leaderName: string | null;
};
export type Outgoing = Invitation & { suffix: string };

function InvitationStatus({ item }: { item: Invitation }) {
    const { t } = useLanguage();
    return (
        <div className="flex flex-wrap items-center gap-2 text-sm">
            <Status value={item.status} />
            {item.pending && (
                <span>
                    {t('expires')} <GroupTime date={item.expires} />
                </span>
            )}
        </div>
    );
}

export function IncomingInvitations({ items }: { items: Page<Incoming> }) {
    const { t } = useLanguage();
    return (
        <Section id="incoming" title={t('sgIncoming')}>
            {!items.data.length && <Empty />}
            {items.data.map((item) => (
                <article
                    key={item.id}
                    className="space-y-3 border-b pb-4 last:border-0"
                    data-test="group-incoming"
                >
                    <InvitationStatus item={item} />
                    {item.details ? (
                        <>
                            <h3 className="text-lg font-semibold">
                                {item.details.name}
                            </h3>
                            <p className="text-sm">
                                {t('leader')} · {item.leaderName}
                            </p>
                            <GroupDetails details={item.details} />
                            <p className="text-sm text-muted-foreground">
                                {t('sgAuthority')}
                            </p>
                        </>
                    ) : (
                        item.pending && <p>{t('unavailable')}</p>
                    )}
                    {item.pending && (
                        <div className="flex flex-wrap gap-2">
                            {item.details && (
                                <ConfirmAction
                                    test="group-accept"
                                    title={t('sgAccept')}
                                    hint={t('sgJoinHint')}
                                    payload={{ operation: 'accept' }}
                                    url={decision.url(item.id)}
                                    confirmTest="group-confirm"
                                >
                                    <strong>{item.details.name}</strong>
                                </ConfirmAction>
                            )}
                            <ConfirmAction
                                test="group-decline"
                                title={t('sgDecline')}
                                hint={t('sgCloseHint')}
                                payload={{ operation: 'decline' }}
                                url={decision.url(item.id)}
                                confirmTest="group-confirm"
                                danger
                            >
                                <strong>{item.details?.name}</strong>
                            </ConfirmAction>
                        </div>
                    )}
                </article>
            ))}
            <GroupPages
                items={items}
                query="incomingPage"
                label={t('sgIncoming')}
            />
        </Section>
    );
}

export function InviteMember({ id }: { id: number }) {
    const { t } = useLanguage();
    const { data, setData, processing, post, reset } = useForm({ mobile: '' });
    const mobile = useGroupField()('mobile');
    return (
        <Section id="invite" title={t('sgInvite')}>
            <p className="text-sm text-muted-foreground">{t('sgInviteHint')}</p>
            <form
                noValidate
                className="grid gap-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    post(invite.url(id), {
                        preserveScroll: true,
                        onSuccess: () => reset(),
                    });
                }}
            >
                <Label htmlFor={mobile.attrs.id}>{t('mobile')}</Label>
                <Input
                    {...mobile.attrs}
                    type="tel"
                    maxLength={24}
                    autoComplete="off"
                    inputMode="tel"
                    value={data.mobile}
                    onChange={(event) => setData('mobile', event.target.value)}
                />
                {mobile.error}
                <Button
                    type="submit"
                    disabled={processing}
                    aria-busy={processing}
                    data-test="group-invite"
                >
                    {t('sgInvite')}
                </Button>
            </form>
        </Section>
    );
}

export function OutgoingInvitations({ items }: { items: Page<Outgoing> }) {
    const { t } = useLanguage();
    return (
        <Section id="outgoing" title={t('sgOutgoing')}>
            {!items.data.length && <Empty />}
            {items.data.map((item) => (
                <div
                    key={item.id}
                    className="space-y-3 border-b pb-4 last:border-0"
                    data-test="group-outgoing"
                >
                    <strong dir="ltr">•••• {item.suffix}</strong>
                    <InvitationStatus item={item} />
                    {item.pending && (
                        <ConfirmAction
                            test="group-cancel"
                            title={t('cancelInvite')}
                            hint={t('cancelInviteHint')}
                            payload={{ operation: 'cancel' }}
                            url={decision.url(item.id)}
                            confirmTest="group-confirm"
                            danger
                        >
                            <strong dir="ltr">•••• {item.suffix}</strong>
                        </ConfirmAction>
                    )}
                </div>
            ))}
            <GroupPages
                items={items}
                query="outgoingPage"
                label={t('sgOutgoing')}
            />
        </Section>
    );
}
