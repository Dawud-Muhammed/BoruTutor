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

type Props = {
    id: string;
    label: string;
    hint: string;
    primary?: boolean;
    destructive?: boolean;
    disabled?: boolean;
    children: ReactNode;
    onConfirm: () => void;
    valid?: boolean;
};
export function Confirmation({
    id,
    label,
    hint,
    primary,
    destructive,
    disabled,
    children,
    onConfirm,
    valid = true,
}: Props) {
    const { t } = useLanguage();
    const [open, set] = useState(false);
    const heading = useRef<HTMLHeadingElement>(null);
    return (
        <Dialog open={open} onOpenChange={set}>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    disabled={disabled}
                    variant={primary ? 'default' : 'outline'}
                    id={destructive ? 'booking-' + id : undefined}
                    data-test={'booking-' + id}
                >
                    {label}
                </Button>
            </DialogTrigger>
            <DialogContent
                className="sm:max-w-xl"
                onOpenAutoFocus={(e) => {
                    e.preventDefault();
                    heading.current?.focus();
                }}
            >
                <DialogTitle ref={heading} tabIndex={-1}>
                    {label}
                </DialogTitle>
                <DialogDescription>{hint}</DialogDescription>
                {children}
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline" type="button">
                            {t('close')}
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        disabled={disabled || !valid}
                        data-test="booking-confirm"
                        variant={destructive ? 'destructive' : 'default'}
                        onClick={() => {
                            set(false);
                            onConfirm();
                        }}
                    >
                        {label}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
