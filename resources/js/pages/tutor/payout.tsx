import { Form, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { FormField } from '@/components/shared/form-field';
import SubmitButton from '@/components/shared/submit-button';
import { Timestamp } from '@/components/shared/timestamp';
import { Frame, Pagination, Table } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { store } from '@/routes/tutor/payout';
import type { Page } from '@/types/workspace';

type Destination = { version: number; masked: string };
type Props = {
    destination: Destination | null;
    version: number;
    history: Page<{ id: number; masked: string | null; time: string }>;
};

function PayoutForm({ version, destination }: Omit<Props, 'history'>) {
    const { auth } = usePage().props;
    const { t } = useLanguage();
    const [withdraw, setWithdraw] = useState(false);
    return (
        <Form
            action={store()}
            className="form-stack min-w-0"
            headers={{ 'X-Profile-Scope': String(auth.user?.id) }}
            transform={(data) => ({
                ...data,
                version,
                operation: withdraw ? 'withdraw' : 'register',
            })}
            resetOnError={['current_password']}
            resetOnSuccess
            disableWhileProcessing
            noValidate
        >
            {destination && (
                <label className="flex min-h-11 items-center gap-3 font-medium">
                    <input
                        type="checkbox"
                        className="size-5 shrink-0 accent-primary"
                        checked={withdraw}
                        onChange={(event) => setWithdraw(event.target.checked)}
                    />
                    {t('comWithdraw')}
                </label>
            )}
            {!withdraw && (
                <FormField
                    name="phone"
                    type="tel"
                    label={t('comPhone')}
                    placeholder="07XX XXX XXX"
                    autoComplete="off"
                    maxLength={26}
                />
            )}
            <FormField
                name="current_password"
                type="password"
                autoComplete="current-password"
                label={t('currentPassword')}
            />
            <SubmitButton
                variant={withdraw ? 'destructive' : 'default'}
                data-test="payout-save"
            >
                {t(withdraw ? 'comWithdraw' : 'save')}
            </SubmitButton>
        </Form>
    );
}

export default function Payout({ destination, version, history }: Props) {
    const { t, format } = useLanguage();
    const { errors } = usePage().props;
    return (
        <Frame title={t('comPayout')} hint={t('comPhoneHint')}>
            <InputError field="version" message={errors.version} />
            <InputError field="form" message={errors.form} />
            <section className="grid min-w-0 items-start gap-6 lg:grid-cols-2">
                <div className="space-y-3 rounded-xl border bg-card p-4">
                    <h2 className="flex items-center gap-2 font-semibold">
                        <ShieldCheck
                            className="size-5 shrink-0 text-link"
                            aria-hidden
                        />
                        {t('active')}
                    </h2>
                    <p
                        data-test="payout-active"
                        data-version={version}
                        role="status"
                    >
                        {destination ? (
                            <bdi className="text-lg font-semibold">
                                {destination.masked}
                            </bdi>
                        ) : (
                            t('comNoDestination')
                        )}
                    </p>
                    {destination && <p>{t('comUnverified')}</p>}
                    <p className="text-sm text-muted-foreground">
                        {t('comPreserve')}
                    </p>
                </div>
                <PayoutForm
                    key={version}
                    version={version}
                    destination={destination}
                />
            </section>
            {history.total > 0 && (
                <section className="space-y-3">
                    <h2 className="workspace-heading">{t('comHistory')}</h2>
                    <Table
                        rows={history.data}
                        caption={t('comHistory')}
                        columns={[
                            {
                                title: t('revision'),
                                cell: (row) => format.number(row.id),
                            },
                            {
                                title: t('comPhone'),
                                cell: (row) => (
                                    <bdi>{row.masked ?? t('none')}</bdi>
                                ),
                            },
                            {
                                title: t('feeEffective'),
                                cell: (row) => <Timestamp value={row.time} />,
                            },
                        ]}
                    />
                    <Pagination items={history} />
                </section>
            )}
        </Frame>
    );
}
