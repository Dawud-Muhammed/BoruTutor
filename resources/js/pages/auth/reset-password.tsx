import { Form } from '@inertiajs/react';
import AuthHeading from '@/components/auth/auth-heading';
import { FormField, PasswordFields } from '@/components/shared/form-field';
import SubmitButton from '@/components/shared/submit-button';
import TextLink from '@/components/text-link';
import { useLanguage } from '@/hooks/use-language';
import { cancel } from '@/routes/flow';
import { update } from '@/routes/password';

export default function ResetPassword({
    passwordRules,
    requiresBackup,
}: {
    passwordRules: string;
    requiresBackup: boolean;
}) {
    const { t } = useLanguage();
    return (
        <>
            <AuthHeading title={t('reset')} description={t('resetHint')} />
            <Form
                action={update()}
                disableWhileProcessing
                className="form-stack"
                noValidate
            >
                {requiresBackup && (
                    <FormField
                        name="recovery_code"
                        type="password"
                        autoComplete="one-time-code"
                        maxLength={100}
                        label={t('backupCode')}
                    />
                )}
                <PasswordFields passwordRules={passwordRules} />
                <SubmitButton size="lg" data-test="reset-password-button">
                    {t('reset')}
                </SubmitButton>
                <div className="flex flex-wrap justify-between gap-3 text-sm">
                    <TextLink
                        href={cancel()}
                        as="button"
                        type="button"
                        data={{ restart: true }}
                    >
                        {t('restart')}
                    </TextLink>
                    <TextLink href={cancel()} as="button" type="button">
                        {t('backLogin')}
                    </TextLink>
                </div>
            </Form>
        </>
    );
}
