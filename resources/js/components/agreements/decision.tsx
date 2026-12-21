import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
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
import type { Change, Controls } from './types';

type Props = {
    controls: Controls;
    change: Change;
    label: string;
    hint: string;
    confirm?: string;
    children?: ReactNode;
    disabled?: boolean;
};
export function Decision({
    controls,
    change,
    label,
    hint,
    confirm,
    children,
    disabled,
}: Props) {
    const { t } = useLanguage();
    const title = useRef<HTMLHeadingElement>(null);
    const [open, setOpen] = useState(false);
    const primary =
        change.operation === 'accept' || change.operation === 'share';
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    data-test={'agreement-' + change.operation}
                    disabled={disabled || controls.busy}
                    variant={primary ? 'default' : 'outline'}
                    className="max-w-full flex-1"
                >
                    {label}
                </Button>
            </DialogTrigger>
            <DialogContent
                className="p-[min(4vw,1.5rem)] sm:max-w-xl"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    title.current?.focus();
                }}
            >
                <DialogTitle ref={title} tabIndex={-1}>
                    {label}
                </DialogTitle>
                <DialogDescription>{hint}</DialogDescription>
                {children}
                <DialogFooter className="flex-wrap">
                    <DialogClose asChild>
                        <Button type="button" variant="outline">
                            {t('cancel')}
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        data-test="agreement-confirm"
                        disabled={controls.busy}
                        onClick={() => {
                            setOpen(false);
                            controls.save(change);
                        }}
                    >
                        {confirm ?? label}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
