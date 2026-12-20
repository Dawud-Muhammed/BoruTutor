import { Form, usePage } from '@inertiajs/react';
import AuthHeading from '@/components/auth/auth-heading';
import GoogleSignIn from '@/components/auth/google-sign-in';
import InputError from '@/components/input-error';
import PasskeyVerify from '@/components/passkey-verify';
import { FormField, MobileField } from '@/components/shared/form-field';
import SubmitButton from '@/components/shared/submit-button';
import TextLink from '@/components/text-link';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useLanguage } from '@/hooks/use-language';
import { register } from '@/routes';
import { create } from '@/routes/legacy';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: import('@/lib/translations').Variants | null;
    canResetPassword: boolean;
    googleEnabled: boolean;
};

export default function Login({
    status,
    canResetPassword,
    googleEnabled,
}: Props) {
    const { t, locale } = useLanguage();
    const { errors } = usePage().props;
    return (
        <>
            <AuthHeading title={t('welcome')} description={t('loginHint')} />
            <InputError
                field="google"
                className="mb-5"
                message={errors.google}
            />
            {status && (
                <p
                    role="status"
                    className="mb-5 rounded-lg bg-secondary p-4 text-sm font-semibold text-secondary-foreground"
                >
                    {status[locale]}
                </p>
            )}
            <Form
                action={store()}
                disableWhileProcessing
                resetOnError={['password']}
                className="form-stack"
                noValidate
            >
                <MobileField login />
                <FormField
                    name="password"
                    type="password"
                    autoComplete="current-password"
                    label={t('password')}
                />
                <div className="-my-1 flex flex-wrap items-center justify-between gap-x-4 text-sm">
                    <Label
                        className="flex min-h-9 cursor-pointer items-center gap-2 font-medium"
                        htmlFor="remember"
                    >
                        <Checkbox
                            name="remember"
                            id="remember"
                            value="1"
                            className="size-5"
                        />
                        {t('remember')}
                    </Label>
                    {canResetPassword && (
                        <TextLink className="py-2" href={request()}>
                            {t('forgot')}
                        </TextLink>
                    )}
                </div>
                <SubmitButton
                    size="lg"
                    className="text-base"
                    data-test="login-button"
                >
                    {t('signIn')}
                </SubmitButton>
            </Form>
            <PasskeyVerify />
            <GoogleSignIn mode="login" enabled={googleEnabled} />
            <div className="mt-6 grid gap-3 text-center text-sm text-muted-foreground">
                <p>
                    {t('newHere')}{' '}
                    <TextLink href={register()}>{t('create')}</TextLink>
                </p>
                <TextLink
                    className="font-medium text-muted-foreground"
                    href={create()}
                >
                    {t('legacyLink')}
                </TextLink>
            </div>
        </>
    );
}
