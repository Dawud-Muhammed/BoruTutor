import { Form } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AuthHeading from '@/components/auth/auth-heading';
import CodeField from '@/components/auth/code-field';
import CodeRequest from '@/components/auth/code-request';
import SubmitButton from '@/components/shared/submit-button';
import TextLink from '@/components/text-link';
import { useLanguage } from '@/hooks/use-language';
import { cancel } from '@/routes/flow';
import { send, verify } from '@/routes/verification';
import type { Verification } from '@/types';

function ResendButton({ seconds }: { seconds: number }) {
    const { t } = useLanguage();
    const [remaining, setRemaining] = useState(seconds);
    useEffect(() => {
        if (seconds <= 0) return;
        const deadline = Date.now() + seconds * 1000;
        const timer = setInterval(() => {
            const left = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            setRemaining(left);
            if (!left) clearInterval(timer);
        }, 1000);
        return () => clearInterval(timer);
    }, [seconds]);
    return (
        <>
            {' '}
            <span role="status" className="sr-only">
                {seconds > 0 && remaining === 0 ? t('codeReady') : ''}
            </span>
            <SubmitButton
                className="mt-2 w-full tabular-nums"
                disabled={remaining > 0}
                variant="ghost"
            >
                {remaining > 0
                    ? t('resendWait', {
                          time:
                              Math.floor(remaining / 60) +
                              ':' +
                              String(remaining % 60).padStart(2, '0'),
                      })
                    : t('resend')}
            </SubmitButton>
        </>
    );
}

export default function VerifyMobile({
    purpose,
    mobile,
    resendAfter,
    deliveryFailed,
}: Verification) {
    const { t } = useLanguage();
    const [version, setVersion] = useState(0);
    useEffect(() => {
        if (version > 0) document.getElementById('code')?.focus();
    }, [version]);
    const recovery = purpose === 'recovery';
    return (
        <>
            <AuthHeading
                title={recovery ? t('verifyRecovery') : t('verifyMobile')}
                description={t(recovery ? 'recoveryHint' : 'verifyHint', {
                    mobile: '\u2068' + mobile + '\u2069',
                })}
            />
            {deliveryFailed && (
                <p role="alert" className="mb-5 text-destructive-foreground">
                    {t('deliveryFailed')}
                </p>
            )}
            <Form
                key={version}
                action={verify()}
                disableWhileProcessing
                className="form-stack"
                noValidate
            >
                <CodeField label={t('smsCode')} />
                <SubmitButton size="lg">{t('verify')}</SubmitButton>
            </Form>
            <CodeRequest
                action={send()}
                resend
                onSuccess={() => setVersion((v) => v + 1)}
            >
                <ResendButton
                    key={version + '-' + resendAfter}
                    seconds={resendAfter}
                />
            </CodeRequest>
            <div className="mt-5 flex flex-wrap items-center justify-between gap-3 border-t pt-5 text-sm">
                <TextLink href={cancel()} as="button" data={{ restart: true }}>
                    {recovery ? t('restart') : t('correct')}
                </TextLink>
                <TextLink href={cancel()} as="button">
                    {purpose === 'change' ? t('cancel') : t('backLogin')}
                </TextLink>
            </div>
        </>
    );
}
