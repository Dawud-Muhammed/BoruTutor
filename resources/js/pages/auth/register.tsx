import { Form, usePage } from '@inertiajs/react';
import AuthHeading from '@/components/auth/auth-heading';
import CodeRequest from '@/components/auth/code-request';
import GoogleSignIn from '@/components/auth/google-sign-in';
import InputError from '@/components/input-error';
import {
    FormField,
    MobileField,
    PasswordFields,
} from '@/components/shared/form-field';
import SubmitButton from '@/components/shared/submit-button';
import TextLink from '@/components/text-link';
import { useLanguage } from '@/hooks/use-language';
import { login } from '@/routes';
import { cancel } from '@/routes/google';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
    googleEnabled: boolean;
    googleRegistration: { name: string; ticket: string } | null;
};

export default function Register({
    passwordRules,
    googleEnabled,
    googleRegistration,
}: Props) {
    const { t } = useLanguage();
    const { errors } = usePage().props;
    return (
        <>
            <AuthHeading
                title={t('join')}
                description={t(
                    googleRegistration ? 'googlePending' : 'joinHint',
                )}
            />
            <InputError
                field={errors.google ? 'google' : 'google_ticket'}
                className="mb-5"
                message={errors.google ?? errors.google_ticket}
            />
            {googleRegistration ? (
                <div className="mb-5 rounded-lg bg-muted p-4 text-sm">
                    <p>{t('googleExisting')}</p>
                    <div className="mt-2 flex flex-wrap items-center gap-x-4">
                        <TextLink href={login()} className="py-2">
                            {t('signIn')}
                        </TextLink>
                        <Form action={cancel()} disableWhileProcessing>
                            <SubmitButton variant="link" className="px-0">
                                {t('googleCancel')}
                            </SubmitButton>
                        </Form>
                    </div>
                </div>
            ) : (
                <GoogleSignIn mode="register" enabled={googleEnabled} />
            )}
            <CodeRequest key={googleRegistration?.ticket} action={store()}>
                {googleRegistration && (
                    <input
                        type="hidden"
                        name="google_ticket"
                        value={googleRegistration.ticket}
                    />
                )}
                <FormField
                    name="name"
                    defaultValue={googleRegistration?.name}
                    autoComplete="name"
                    maxLength={255}
                    label={t('name')}
                />
                <MobileField />
                <PasswordFields register passwordRules={passwordRules} />
                <SubmitButton
                    size="lg"
                    className="text-base"
                    data-test="register-user-button"
                >
                    {t('create')}
                </SubmitButton>
            </CodeRequest>
            {!googleRegistration && (
                <p className="mt-6 text-center text-sm text-muted-foreground">
                    {t('existing')}{' '}
                    <TextLink href={login()}>{t('signIn')}</TextLink>
                </p>
            )}
        </>
    );
}
