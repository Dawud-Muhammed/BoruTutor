import { Form, Head, usePage } from '@inertiajs/react';
import GoogleSignIn from '@/components/auth/google-sign-in';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ManagePasskeys from '@/components/manage-passkeys';
import ManageTwoFactor from '@/components/manage-two-factor';
import { FormField, PasswordFields } from '@/components/shared/form-field';
import SubmitButton from '@/components/shared/submit-button';
import { useLanguage } from '@/hooks/use-language';
import { disconnect } from '@/routes/google';
import { destroy } from '@/routes/sessions';
import { update } from '@/routes/user-password';
import type { Passkey } from '@/types';

type Props = {
    passwordRules: string;
    googleEnabled: boolean;
    googleLinked: boolean;
    canManageTwoFactor: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
    canManagePasskeys: boolean;
    passkeys: Passkey[];
};

export default function Security(props: Props) {
    const { t } = useLanguage();
    const { errors } = usePage().props;
    return (
        <>
            <Head title={t('security')} />
            <InputError message={errors.google} />
            <section className="section">
                <Heading title={t('updatePassword')} />
                <Form
                    action={update()}
                    disableWhileProcessing
                    resetOnSuccess
                    options={{ preserveScroll: true }}
                    className="form-stack"
                    noValidate
                >
                    <FormField
                        type="password"
                        name="current_password"
                        label={t('currentPassword')}
                        autoComplete="current-password"
                    />
                    <PasswordFields passwordRules={props.passwordRules} />
                    <SubmitButton
                        className="justify-self-start"
                        data-test="update-password-button"
                    >
                        {t('updatePassword')}
                    </SubmitButton>
                </Form>
            </section>
            {(props.googleEnabled ||
                props.googleLinked ||
                import.meta.env.DEV) && (
                <section className="section">
                    <Heading
                        title={t('googleTitle')}
                        description={t(
                            props.googleLinked
                                ? 'googleConnected'
                                : 'googleHint',
                        )}
                    />
                    {props.googleLinked ? (
                        <Form
                            action={disconnect()}
                            disableWhileProcessing
                            options={{ preserveScroll: true }}
                        >
                            <SubmitButton variant="outline">
                                {t('googleDisconnect')}
                            </SubmitButton>
                        </Form>
                    ) : (
                        <div className="max-w-sm">
                            <GoogleSignIn
                                mode="connect"
                                enabled={props.googleEnabled}
                            />
                        </div>
                    )}
                </section>
            )}
            {props.canManageTwoFactor && (
                <ManageTwoFactor
                    enabled={!!props.twoFactorEnabled}
                    requiresConfirmation={!!props.requiresConfirmation}
                />
            )}
            {props.canManagePasskeys && (
                <ManagePasskeys passkeys={props.passkeys} />
            )}
            <section className="section">
                <Heading
                    title={t('sessions')}
                    description={t('sessionsHint')}
                />
                <Form
                    action={destroy()}
                    disableWhileProcessing
                    options={{ preserveScroll: true }}
                >
                    <SubmitButton variant="outline">{t('revoke')}</SubmitButton>
                </Form>
            </section>
        </>
    );
}
