import { Form } from '@inertiajs/react';
import SubmitButton from '@/components/shared/submit-button';
import { useLanguage } from '@/hooks/use-language';
import { connect, start } from '@/routes/google';

type Props = {
    enabled: boolean;
    mode: 'login' | 'register' | 'connect';
};

export default function GoogleSignIn({ enabled, mode }: Props) {
    const { t } = useLanguage();
    if (!enabled && !import.meta.env.DEV) return null;

    const linking = mode === 'connect';
    return (
        <Form
            action={linking ? connect() : start()}
            disableWhileProcessing
            className={mode === 'login' ? 'mt-3' : undefined}
        >
            <SubmitButton
                variant="outline"
                disabled={!enabled}
                aria-describedby={enabled ? undefined : 'google-unavailable'}
                className="min-h-12 w-full gap-2.5 border-[#747775] bg-white font-medium text-[#1f1f1f] hover:bg-neutral-50 hover:text-[#1f1f1f]"
            >
                <svg aria-hidden="true" className="size-5" viewBox="0 0 24 24">
                    <path
                        fill="#4285F4"
                        d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.76h3.57c2.09-1.92 3.27-4.75 3.27-8.09Z"
                    />
                    <path
                        fill="#34A853"
                        d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.76c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84A11 11 0 0 0 12 23Z"
                    />
                    <path
                        fill="#FBBC05"
                        d="M5.84 14.11a6.61 6.61 0 0 1 0-4.22V7.05H2.18a11 11 0 0 0 0 9.9l3.66-2.84Z"
                    />
                    <path
                        fill="#EA4335"
                        d="M12 5.36c1.62 0 3.06.56 4.2 1.64l3.15-3.15A10.58 10.58 0 0 0 12 1a11 11 0 0 0-9.82 6.05l3.66 2.84C6.71 7.29 9.14 5.36 12 5.36Z"
                    />
                </svg>
                {t(linking ? 'googleConnect' : 'googleContinue')}
            </SubmitButton>
            {!enabled && (
                <p
                    id="google-unavailable"
                    className="mt-2 text-center text-sm text-muted-foreground"
                >
                    {t('googleUnavailable')}
                </p>
            )}
            {mode === 'register' && (
                <div className="my-4 flex items-center gap-4 text-sm text-muted-foreground before:h-px before:flex-1 before:bg-border after:h-px after:flex-1 after:bg-border">
                    {t('or')}
                </div>
            )}
        </Form>
    );
}
