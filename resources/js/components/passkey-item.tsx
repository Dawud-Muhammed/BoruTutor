import { Form } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import SubmitButton from '@/components/shared/submit-button';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useLanguage } from '@/hooks/use-language';
import { destroy } from '@/routes/passkey';
import type { Passkey } from '@/types';

export default function PasskeyItem({ passkey }: { passkey: Passkey }) {
    const { t, format } = useLanguage();
    return (
        <div className="flex items-center justify-between gap-2 border-t pt-4">
            <div className="min-w-0 text-sm text-muted-foreground">
                <p className="font-semibold text-foreground">{passkey.name}</p>
                {passkey.authenticator && <p>{passkey.authenticator}</p>}
                <p>
                    {t('added')} {format.date(passkey.created_at)}
                </p>
                {passkey.last_used_at && (
                    <p>
                        {t('lastUsed')} {format.date(passkey.last_used_at)}
                    </p>
                )}
            </div>
            <Dialog>
                <DialogTrigger asChild>
                    <Button
                        size="icon"
                        variant="ghost"
                        className="shrink-0 text-destructive-foreground"
                        aria-label={t('removePasskey') + ' ' + passkey.name}
                    >
                        <Trash2 />
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogTitle>{t('removePasskey')}</DialogTitle>
                    <DialogDescription>
                        <strong>{passkey.name}</strong> · {t('removeHint')}
                    </DialogDescription>
                    <Form
                        action={destroy(passkey.id)}
                        options={{ preserveScroll: true }}
                        onSuccess={() => {
                            requestAnimationFrame(() =>
                                document.getElementById('add-passkey')?.focus(),
                            );
                        }}
                        disableWhileProcessing
                    >
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="secondary">
                                    {t('cancel')}
                                </Button>
                            </DialogClose>
                            <SubmitButton variant="destructive">
                                {t('removePasskey')}
                            </SubmitButton>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
