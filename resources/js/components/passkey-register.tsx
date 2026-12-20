import { UserCancelledError } from '@laravel/passkeys';
import { router } from '@inertiajs/react';
import { usePasskeyRegister } from '@laravel/passkeys/react';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { FormField } from '@/components/shared/form-field';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useLanguage } from '@/hooks/use-language';
import { registrationOptions, store } from '@/routes/passkey';

export default function PasskeyRegistration() {
    const { t } = useLanguage();
    const [submitted, setSubmitted] = useState(false);
    const [name, setName] = useState('');
    const [open, setOpen] = useState(false);
    const interacted = useRef(false);
    useEffect(() => {
        if (interacted.current)
            document
                .getElementById(open ? 'passkey-name' : 'add-passkey')
                ?.focus();
    }, [open]);
    function close() {
        setName('');
        setOpen(false);
        setSubmitted(false);
    }
    const { register, isLoading, errorInstance, isSupported } =
        usePasskeyRegister({
            routes: { options: registrationOptions.url(), submit: store.url() },
            onSuccess: () => {
                close();
                router.reload({ only: ['passkeys'] });
            },
        });
    if (!isSupported)
        return (
            <p className="text-sm text-muted-foreground">
                {t('passkeyUnsupported')}
            </p>
        );
    if (!open)
        return (
            <Button
                id="add-passkey"
                variant="outline"
                onClick={() => {
                    interacted.current = true;
                    setOpen(true);
                }}
            >
                {t('addPasskey')}
            </Button>
        );
    return (
        <form
            className="form-stack"
            onSubmit={(event) => {
                event.preventDefault();
                if (!isLoading && name.trim()) {
                    setSubmitted(true);
                    void register(name.trim());
                }
            }}
        >
            <FormField
                id="passkey-name"
                name="name"
                label={t('passkeyName')}
                hint={t('passkeyNameHint')}
                maxLength={255}
                autoComplete="off"
                value={name}
                onChange={(event) => setName(event.target.value)}
            />
            <InputError
                message={
                    submitted && errorInstance
                        ? t(
                              errorInstance instanceof UserCancelledError
                                  ? 'passkeyCancelled'
                                  : 'passkeyRegisterError',
                          )
                        : undefined
                }
            />
            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={isLoading || !name.trim()}>
                    {isLoading && <Spinner />}
                    {t('registerPasskey')}
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    onClick={close}
                    disabled={isLoading}
                >
                    {t('cancel')}
                </Button>
            </div>
        </form>
    );
}
