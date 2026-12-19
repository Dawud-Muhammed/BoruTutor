import { router, useHttp } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useClipboard } from '@/hooks/use-clipboard';
import { useLanguage } from '@/hooks/use-language';
import { confirm, enable, qrCode } from '@/routes/two-factor';

type SetupData = { svg: string; url: string };

function SetupKey({ secret }: { secret: string }) {
    const { t } = useLanguage();
    const [copied, copy] = useClipboard();
    const [failed, setFailed] = useState(false);
    return (
        <div className="grid gap-2">
            <Label htmlFor="setup-key">{t('setupKey')}</Label>
            <div className="flex items-center gap-2">
                <Input
                    id="setup-key"
                    readOnly
                    value={secret}
                    onFocus={(e) => e.target.select()}
                />
                <Button
                    size="icon"
                    variant="outline"
                    className="shrink-0"
                    aria-label={copied ? t('copied') : t('copy')}
                    onClick={async () => setFailed(!(await copy(secret)))}
                >
                    {copied ? <Check /> : <Copy />}
                </Button>
            </div>
            <InputError message={failed ? t('failed') : undefined} />
        </div>
    );
}

function Confirmation() {
    const { t } = useLanguage();
    const check = useHttp({ code: '' });
    const [failed, setFailed] = useState(false);
    return (
        <form
            className="grid gap-3"
            noValidate
            onSubmit={async (event) => {
                event.preventDefault();
                if (check.processing) return;
                setFailed(false);
                try {
                    await check.submit(confirm(), {
                        onSuccess: () => router.reload(),
                    });
                } catch {
                    setFailed(true);
                }
            }}
        >
            <Label htmlFor="code">{t('totpHint')}</Label>
            <Input
                id="code"
                name="code"
                type="text"
                inputMode="numeric"
                autoComplete="one-time-code"
                maxLength={6}
                value={check.data.code}
                onChange={(e) => check.setData('code', e.target.value)}
                required
                aria-invalid={check.hasErrors}
                aria-describedby={
                    check.hasErrors || failed ? 'confirm-error' : undefined
                }
            />
            <InputError
                id="confirm-error"
                message={
                    check.hasErrors
                        ? t('invalidCode')
                        : failed
                          ? t('failed')
                          : undefined
                }
            />
            <Button
                disabled={
                    check.processing ||
                    check.wasSuccessful ||
                    check.data.code.length < 6
                }
                type="submit"
            >
                {check.processing && <Spinner />}
                {t('confirm')}
            </Button>
        </form>
    );
}

export default function TwoFactorSetupModal({
    requiresConfirmation,
}: {
    requiresConfirmation: boolean;
}) {
    const { t } = useLanguage();
    const [open, setOpen] = useState(false);
    const [setup, setSetup] = useState<{ svg: string; secret: string } | null>(
        null,
    );
    const [failed, setFailed] = useState(false);
    const { submit, processing } = useHttp();
    async function start() {
        setFailed(false);
        try {
            await submit(enable());
            const response = await fetch(qrCode.url(), {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (!response.ok) throw new Error();
            const { svg, url }: SetupData = await response.json();
            const secret = new URL(url).searchParams.get('secret');
            if (!secret || !svg) throw new Error();
            setSetup({ svg, secret });
        } catch {
            setFailed(true);
        }
    }
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (next) void start();
                else {
                    setSetup(null);
                    if (!requiresConfirmation) router.reload();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button disabled={processing}>{t('enable')}</Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-md">
                <DialogTitle>{t('enable')}</DialogTitle>
                <DialogDescription>{t('setupHint')}</DialogDescription>
                {failed ? (
                    <>
                        <InputError message={t('failed')} />
                        <Button onClick={start}>{t('retry')}</Button>
                    </>
                ) : setup ? (
                    <>
                        <img
                            alt={t('setupKey')}
                            className="mx-auto size-52 max-w-full rounded-md bg-white p-3"
                            src={
                                'data:image/svg+xml,' +
                                encodeURIComponent(setup.svg)
                            }
                        />
                        <SetupKey secret={setup.secret} />
                        {requiresConfirmation && <Confirmation />}
                    </>
                ) : (
                    <Spinner className="mx-auto" />
                )}
            </DialogContent>
        </Dialog>
    );
}
