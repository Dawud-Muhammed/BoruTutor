import { Form } from '@inertiajs/react';
import { ContactRound, UsersRound } from 'lucide-react';
import type { Relationship, FamilyProps } from './types';
import InputError from '@/components/input-error';
import ConfirmAction from '@/components/participation/confirm-action';
import { Timestamp } from '@/components/shared/timestamp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Empty, Pagination } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { change, request } from '@/routes/family';

const statuses = {
    pending: 'pending',
    accepted: 'familyAccepted',
    declined: 'familyDeclined',
    cancelled: 'cancelled',
    revoked: 'familyRevoked',
    expired: 'familyExpired',
} as const;

const prompts = {
    accept: ['familyAccept', 'familyPermission'],
    decline: ['familyDecline', 'familyDeclineHint'],
    cancel: ['familyCancel', 'familyCancelHint'],
    revoke: ['familyRevoke', 'familyRevokeHint'],
} as const;

function RequestForm() {
    const { t } = useLanguage();
    return (
        <section className="grid min-w-0 gap-4 rounded-xl border bg-card p-4 sm:p-6">
            <h2 className="flex items-center gap-2 text-lg font-semibold">
                <ContactRound aria-hidden className="shrink-0 text-link" />
                {t('familyRequest')}
            </h2>
            <p
                className="max-w-prose text-sm leading-relaxed text-muted-foreground"
                id="request-hint"
            >
                {t('familyRequestHint')}
            </p>
            <Form
                action={request()}
                className="flex flex-wrap items-end gap-3"
                resetOnSuccess
                noValidate
                disableWhileProcessing
                options={{ preserveState: 'errors' }}
            >
                {({ errors, processing }) => (
                    <>
                        <div className="grid min-w-0 flex-[1_1_15rem] gap-2">
                            <Label htmlFor="family-mobile">
                                {t('familyMobile')}
                            </Label>
                            <Input
                                id="family-mobile"
                                data-test="family-mobile"
                                type="tel"
                                name="mobile"
                                inputMode="tel"
                                autoComplete="off"
                                required
                                maxLength={30}
                                aria-invalid={!!errors.mobile}
                                aria-describedby={
                                    errors.mobile
                                        ? 'request-hint family-mobile-error'
                                        : 'request-hint'
                                }
                            />
                            <InputError
                                id="family-mobile-error"
                                field="mobile"
                                message={errors.mobile}
                            />
                        </div>
                        <Button
                            type="submit"
                            data-test="family-send"
                            disabled={processing}
                        >
                            {t('familySend')}
                        </Button>
                        <Button type="reset" variant="outline">
                            {t('cancel')}
                        </Button>
                    </>
                )}
            </Form>
        </section>
    );
}

function LinkCard({ link }: { link: Relationship }) {
    const { t } = useLanguage();
    const identity =
        link.name ?? (link.suffix ? '•••• ' + link.suffix : t('unavailable'));
    return (
        <li
            data-test={'family-link-' + link.id}
            className="flex min-w-0 flex-col gap-4 rounded-xl border bg-card p-4"
        >
            <div className="flex min-w-0 items-center gap-3">
                <span
                    aria-hidden
                    className="grid size-11 shrink-0 place-items-center rounded-full bg-secondary font-bold text-secondary-foreground"
                >
                    {link.name ? (
                        Array.from(link.name)[0]
                    ) : (
                        <UsersRound className="size-5" />
                    )}
                </span>
                <div className="min-w-0 space-y-1">
                    <p className="text-sm font-semibold text-muted-foreground">
                        {t(link.incoming ? 'guardian' : 'student')}
                    </p>
                    <h3 className="font-semibold [overflow-wrap:anywhere]">
                        {identity}
                    </h3>
                </div>
            </div>
            <div className="space-y-1 text-sm">
                <p className="font-semibold text-link">
                    {t(statuses[link.status])}
                </p>
                {link.expires && (
                    <p>
                        {t('expires')} <Timestamp value={link.expires} />
                    </p>
                )}
                {link.incoming && link.status === 'pending' && (
                    <p className="mt-3 leading-relaxed">
                        {t('familyPermission')}
                    </p>
                )}
            </div>
            {link.operations.length > 0 && (
                <div className="mt-auto flex flex-wrap gap-2">
                    {link.operations.map((operation) => (
                        <ConfirmAction
                            key={operation}
                            title={t(prompts[operation][0])}
                            hint={t(prompts[operation][1])}
                            test={'family-' + operation + '-' + link.id}
                            url={change.url(link.id)}
                            payload={{ operation }}
                            danger={operation === 'revoke'}
                            confirmTest="family-confirm"
                        >
                            <strong>{identity}</strong>
                        </ConfirmAction>
                    ))}
                </div>
            )}
        </li>
    );
}

export default function Relationships({ links }: Pick<FamilyProps, 'links'>) {
    const { t } = useLanguage();
    return (
        <>
            <RequestForm />
            <section className="grid min-w-0 gap-4">
                <h2 className="text-xl font-semibold">{t('familyLinks')}</h2>
                {links.data.length ? (
                    <>
                        <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            {links.data.map((link) => (
                                <LinkCard key={link.id} link={link} />
                            ))}
                        </ul>
                        <Pagination items={links} />
                    </>
                ) : (
                    <Empty message={t('familyEmpty')} />
                )}
            </section>
        </>
    );
}
