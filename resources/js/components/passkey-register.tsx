import { router } from '@inertiajs/react';
import { usePasskeyRegister } from '@laravel/passkeys/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { FormField } from '@/components/shared/form-field';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useLanguage } from '@/hooks/use-language';
import { registrationOptions, store } from '@/routes/passkey';

export default function PasskeyRegistration() {
    const { t } = useLanguage();
    const [name, setName] = useState('');
    const [open, setOpen] = useState(false);
    function close() {
        setName('');
        setOpen(false);
    }
    const { register, isLoading, error, isSupported } = usePasskeyRegister({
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
            <Button variant="outline" onClick={() => setOpen(true)}>
                {t('addPasskey')}
            </Button>
        );
    return (
        <form
            className="form-stack"
            onSubmit={(event) => {
                event.preventDefault();
                if (!isLoading && name.trim()) void register(name.trim());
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
                message={error ? t('passkeyRegisterError') : undefined}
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
