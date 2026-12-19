import { Form } from '@inertiajs/react';
import AuthHeading from '@/components/auth/auth-heading';
import SecondFactor from '@/components/auth/second-factor';
import SubmitButton from '@/components/shared/submit-button';
import TextLink from '@/components/text-link';
import { useLanguage } from '@/hooks/use-language';
import { cancel } from '@/routes/flow';
import { store } from '@/routes/two-factor/login';

export default function TwoFactorChallenge() {
    const { t } = useLanguage();
    return (
        <>
            <AuthHeading
                title={t('twoFactor')}
                description={t('twoFactorLoginHint')}
            />
            <Form
                action={store()}
                disableWhileProcessing
                className="form-stack"
                resetOnError
                noValidate
            >
                <SecondFactor />
                <SubmitButton size="lg">{t('continue')}</SubmitButton>
                <TextLink
                    href={cancel()}
                    as="button"
                    type="button"
                    className="text-center text-sm"
                >
                    {t('cancel')}
                </TextLink>
            </Form>
        </>
    );
}
