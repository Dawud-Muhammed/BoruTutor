import AuthHeading from '@/components/auth/auth-heading';
import CodeRequest from '@/components/auth/code-request';
import SecondFactor from '@/components/auth/second-factor';
import { FormField, MobileField } from '@/components/shared/form-field';
import SubmitButton from '@/components/shared/submit-button';
import TextLink from '@/components/text-link';
import { useLanguage } from '@/hooks/use-language';
import { login } from '@/routes';
import { store } from '@/routes/legacy';

export default function Legacy() {
    const { t } = useLanguage();
    return (
        <>
            <AuthHeading title={t('legacy')} description={t('legacyHint')} />
            <CodeRequest action={store()}>
                <FormField
                    type="email"
                    name="email"
                    label={t('email')}
                    autoComplete="username"
                    maxLength={255}
                />
                <FormField
                    type="password"
                    name="password"
                    label={t('password')}
                    autoComplete="current-password"
                />
                <SecondFactor optional />
                <MobileField />
                <SubmitButton size="lg">{t('sendCode')}</SubmitButton>
                <TextLink href={login()} className="text-center text-sm">
                    {t('backLogin')}
                </TextLink>
            </CodeRequest>
        </>
    );
}
