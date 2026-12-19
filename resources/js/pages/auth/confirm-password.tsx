import { Form } from '@inertiajs/react';
import AuthHeading from '@/components/auth/auth-heading';
import PasskeyVerify from '@/components/passkey-verify';
import { FormField } from '@/components/shared/form-field';
import SubmitButton from '@/components/shared/submit-button';
import TextLink from '@/components/text-link';
import { useLanguage } from '@/hooks/use-language';
import { dashboard } from '@/routes';
import { store } from '@/routes/password/confirm';

export default function ConfirmPassword() {
    const { t } = useLanguage();
    return (
        <>
            <AuthHeading
                title={t('confirmIdentity')}
                description={t('confirmHint')}
            />
            <Form
                action={store()}
                disableWhileProcessing
                className="form-stack"
                resetOnError
                noValidate
            >
                <FormField
                    type="password"
                    name="password"
                    autoComplete="current-password"
                    label={t('password')}
                />
                <SubmitButton size="lg" data-test="confirm-password-button">
                    {t('confirmPassword')}
                </SubmitButton>
            </Form>
            <PasskeyVerify confirmation />
            <p className="mt-6 text-center text-sm">
                <TextLink href={dashboard()}>{t('cancel')}</TextLink>
            </p>
        </>
    );
}
