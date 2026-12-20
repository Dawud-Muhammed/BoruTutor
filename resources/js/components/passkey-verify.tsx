import { UserCancelledError } from '@laravel/passkeys';
import { router } from '@inertiajs/react';
import { usePasskeyVerify } from '@laravel/passkeys/react';
import { KeyRound } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useLanguage } from '@/hooks/use-language';
import { dashboard } from '@/routes';
import { confirmOptions, confirm, login, loginOptions } from '@/routes/passkey';

export default function PasskeyVerify({
    confirmation = false,
}: {
    confirmation?: boolean;
}) {
    const { t } = useLanguage();
    const { verify, isLoading, errorInstance, isSupported } = usePasskeyVerify({
        routes: confirmation
            ? { options: confirmOptions.url(), submit: confirm.url() }
            : { options: loginOptions.url(), submit: login.url() },
        onSuccess: (response) =>
            router.visit(response.redirect ?? dashboard.url()),
    });
    if (!isSupported) return null;
    return (
        <>
            <div className="my-4 flex items-center gap-4 text-sm text-muted-foreground before:h-px before:flex-1 before:bg-border after:h-px after:flex-1 after:bg-border">
                {t('or')}
            </div>
            <Button
                type="button"
                variant="outline"
                onClick={verify}
                disabled={isLoading}
                className="min-h-12 w-full"
            >
                {isLoading ? <Spinner /> : <KeyRound />}
                {confirmation ? t('passkeyConfirm') : t('passkeyLogin')}
            </Button>
            <InputError
                className="mt-2"
                message={
                    errorInstance
                        ? t(
                              errorInstance instanceof UserCancelledError
                                  ? 'passkeyCancelled'
                                  : 'passkeyError',
                          )
                        : undefined
                }
            />
        </>
    );
}
