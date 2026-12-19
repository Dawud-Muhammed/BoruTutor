import AuthHeading from '@/components/auth/auth-heading';
import CodeRequest from '@/components/auth/code-request';
import { MobileField } from '@/components/shared/form-field';
import SubmitButton from '@/components/shared/submit-button';
import TextLink from '@/components/text-link';
import { useLanguage } from '@/hooks/use-language';
import { login } from '@/routes';
import { recover } from '@/routes/password';

export default function ForgotPassword() {
    const { t } = useLanguage();
    return (
        <>
            <AuthHeading title={t('forgot')} description={t('recoverHint')} />
            <CodeRequest action={recover()}>
                <MobileField />
                <SubmitButton size="lg">{t('sendCode')}</SubmitButton>
                <TextLink className="text-center text-sm" href={login()}>
                    {t('backLogin')}
                </TextLink>
            </CodeRequest>
        </>
    );
}
