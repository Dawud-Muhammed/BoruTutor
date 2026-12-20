import { Form, Head, usePage } from '@inertiajs/react';
import GoogleSignIn from '@/components/auth/google-sign-in';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ManagePasskeys from '@/components/manage-passkeys';
import ManageTwoFactor from '@/components/manage-two-factor';
import { FormField, PasswordFields } from '@/components/shared/form-field';
import ConfirmAction from '@/components/shared/confirm-action';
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
    const { errors, workspace } = usePage().props;
    const privileged =
        workspace?.category === 'staff' || workspace?.category === 'owner';
    const factor = props.canManageTwoFactor && (
        <ManageTwoFactor
            mandatory={privileged}
            enabled={!!props.twoFactorEnabled}
            requiresConfirmation={!!props.requiresConfirmation}
        />
    );
    if (privileged && !props.twoFactorEnabled) {
        return (
            <>
                <Head title={t('security')} />
                {factor}
            </>
        );
    }
    return (
        <>
            <Head title={t('security')} />
            <InputError field="google" message={errors.google} />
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
            {!privileged &&
                (props.googleEnabled ||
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
                            <ConfirmAction
                                action={disconnect()}
                                label={t('googleDisconnect')}
                                hint={t('disconnectHint')}
                            />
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
            {factor}
            {props.canManagePasskeys && (
                <ManagePasskeys passkeys={props.passkeys} />
            )}
            <section className="section">
                <Heading
                    title={t('sessions')}
                    description={t('sessionsHint')}
                />
                <ConfirmAction
                    action={destroy()}
                    label={t('revoke')}
                    hint={t('revokeHint')}
                />
            </section>
        </>
    );
}
