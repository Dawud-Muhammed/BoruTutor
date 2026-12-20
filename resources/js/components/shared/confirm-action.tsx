import { Form } from '@inertiajs/react';
import type { UrlMethodPair } from '@inertiajs/core';
import { useState } from 'react';
import SubmitButton from '@/components/shared/submit-button';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogTrigger,
    DialogContent,
    DialogTitle,
    DialogDescription,
    DialogFooter,
    DialogClose,
} from '@/components/ui/dialog';
import { useLanguage } from '@/hooks/use-language';

export default function ConfirmAction({
    action,
    label,
    hint,
    onConfirmed,
}: {
    action: UrlMethodPair;
    label: string;
    hint: string;
    onConfirmed?: () => void;
}) {
    const [open, setOpen] = useState(false);
    const { t } = useLanguage();
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button type="button" variant="outline">
                    {label}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{label}</DialogTitle>
                <DialogDescription>{hint}</DialogDescription>
                <Form
                    action={action}
                    options={{ preserveScroll: true }}
                    disableWhileProcessing
                    onSuccess={() => {
                        setOpen(false);
                        onConfirmed?.();
                    }}
                >
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                {t('cancel')}
                            </Button>
                        </DialogClose>
                        <SubmitButton
                            data-test="confirm-action"
                            variant="destructive"
                        >
                            {t('confirmAction')}
                        </SubmitButton>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    );
}
