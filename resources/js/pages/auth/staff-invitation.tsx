import { Form } from '@inertiajs/react';
import AuthHeading from '@/components/auth/auth-heading';
import {
    FormField,
    MobileField,
    PasswordFields,
} from '@/components/shared/form-field';
import SubmitButton from '@/components/shared/submit-button';
import TextLink from '@/components/text-link';
import { useLanguage } from '@/hooks/use-language';
import { login } from '@/routes';
import { accept } from '@/routes/invitation';

export default function StaffInvitation({
    passwordRules,
}: {
    passwordRules: string;
}) {
    const { t } = useLanguage();
    return (
        <>
            <AuthHeading
                title={t('staffWelcome')}
                description={t('staffInvitationHint')}
            />
            <Form
                action={accept()}
                disableWhileProcessing
                resetOnSuccess
                resetOnError={['code']}
                className="form-stack"
                noValidate
            >
                <MobileField />
                <FormField
                    name="code"
                    type="password"
                    autoComplete="one-time-code"
                    maxLength={32}
                    autoCapitalize="none"
                    spellCheck={false}
                    label={t('staffInviteCode')}
                />
                <PasswordFields register passwordRules={passwordRules} />
                <SubmitButton size="lg">{t('staffAcceptButton')}</SubmitButton>
                <TextLink href={login()}>{t('backLogin')}</TextLink>
            </Form>
        </>
    );
}
