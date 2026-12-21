import { router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
    DialogClose,
} from '@/components/ui/dialog';
import { useLanguage } from '@/hooks/use-language';

type Props = {
    title: string;
    hint: string;
    test: string;
    url: string;
    payload?: Record<string, string | boolean | number | null>;
    danger?: boolean;
    disabled?: boolean;
    confirmTest: string;
    children?: ReactNode;
};

export default function ConfirmAction({
    title,
    hint,
    test,
    url,
    payload,
    danger,
    disabled,
    confirmTest,
    children,
}: Props) {
    const { t } = useLanguage();
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);

    function submit() {
        if (busy || disabled) return;
        setBusy(true);
        router.post(
            url,
            { ...payload, confirmed: true },
            {
                preserveScroll: true,
                onFinish: () => {
                    setBusy(false);
                    setOpen(false);
                },
            },
        );
    }

    return (
        <Dialog open={open} onOpenChange={(next) => !busy && setOpen(next)}>
            <DialogTrigger asChild>
                <Button
                    variant={danger ? 'outline' : 'default'}
                    type="button"
                    disabled={disabled}
                    data-test={test}
                >
                    {title}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{hint}</DialogDescription>
                </DialogHeader>
                {children}
                <DialogFooter>
                    <DialogClose asChild>
                        <Button type="button" variant="outline" disabled={busy}>
                            {t('cancel')}
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        disabled={busy || disabled}
                        aria-busy={busy}
                        variant={danger ? 'destructive' : 'default'}
                        onClick={submit}
                        data-test={confirmTest}
                    >
                        {title}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
