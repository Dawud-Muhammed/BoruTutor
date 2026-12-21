import { router, usePage } from '@inertiajs/react';
import type { RequestPayload } from '@inertiajs/core';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { FieldError } from '@/components/input-error';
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

export function useProfileWrite() {
    const {
        auth: { user },
    } = usePage().props;
    const [busy, setBusy] = useState(false);
    const [progress, setProgress] = useState(0);
    const active = useRef(false);

    function send(
        url: string,
        data: RequestPayload,
        method: 'post' | 'delete' = 'post',
    ) {
        if (!user || active.current) return;
        active.current = true;
        setBusy(true);
        setProgress(0);
        router.visit(url, {
            method,
            data,
            headers: { 'X-Profile-Scope': String(user.id) },
            preserveScroll: true,
            preserveState: 'errors',
            onProgress: (event) => setProgress(event?.percentage ?? 0),
            onFinish: () => {
                active.current = false;
                setBusy(false);
            },
        });
    }
    return { send, busy, progress };
}

export function ProfileErrors() {
    const { errors } = usePage().props;
    const { t } = useLanguage();
    const summary = useRef<HTMLDivElement>(null);
    useEffect(() => {
        if (Object.keys(errors).length) summary.current?.focus();
    }, [errors]);
    if (!Object.keys(errors).length) return null;
    return (
        <div
            ref={summary}
            tabIndex={-1}
            role="alert"
            className="space-y-2 rounded-xl border border-destructive bg-card p-4 text-destructive-foreground"
        >
            <p className="font-semibold">{t('prCheck')}</p>
            <ul className="list-disc ps-5">
                {Object.entries(errors).map(([field, message]) => {
                    const id = field.split('.')[0];
                    const error = (
                        <FieldError
                            key={message}
                            message={message}
                            field={field}
                        />
                    );
                    return (
                        <li key={field}>
                            {[
                                'version',
                                'form',
                                'revision',
                                'decision',
                            ].includes(id) ? (
                                error
                            ) : (
                                <a
                                    href={'#pr-' + id}
                                    className="inline-block py-1 underline"
                                    onClick={(e) => {
                                        const target =
                                            document.getElementById(
                                                'pr-' + field,
                                            ) ??
                                            document.getElementById('pr-' + id);
                                        if (target) {
                                            e.preventDefault();
                                            target.focus();
                                            target.scrollIntoView({
                                                block: 'center',
                                            });
                                        }
                                    }}
                                >
                                    {error}
                                </a>
                            )}
                        </li>
                    );
                })}
            </ul>
            <Button
                type="button"
                variant="outline"
                onClick={() => window.location.reload()}
            >
                {t('prReload')}
            </Button>
        </div>
    );
}

type Props = {
    url: string;
    payload: RequestPayload;
    label: string;
    hint: string;
    test: string;
    children?: ReactNode;
    disabled?: boolean;
    remove?: boolean;
    danger?: boolean;
};

export function ConfirmProfile({
    url,
    payload,
    label,
    hint,
    test,
    children,
    disabled,
    remove,
    danger,
}: Props) {
    const { t } = useLanguage();
    const { busy, send } = useProfileWrite();
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    data-test={test}
                    variant={danger ? 'outline' : 'default'}
                    disabled={disabled || busy}
                >
                    {label}
                </Button>
            </DialogTrigger>
            <DialogContent className="overflow-auto">
                <DialogTitle className="pe-10 leading-snug">
                    {label}
                </DialogTitle>
                <DialogDescription>{hint}</DialogDescription>
                {children && (
                    <div className="space-y-3 rounded-lg bg-muted p-4 text-sm wrap-anywhere">
                        {children}
                    </div>
                )}
                <DialogFooter>
                    <DialogClose asChild>
                        <Button type="button" variant="outline">
                            {t('cancel')}
                        </Button>
                    </DialogClose>
                    <DialogClose asChild>
                        <Button
                            type="button"
                            data-test="confirm-profile"
                            variant={danger ? 'destructive' : 'default'}
                            disabled={disabled || busy}
                            onClick={() =>
                                send(url, payload, remove ? 'delete' : 'post')
                            }
                        >
                            {t('confirm')}
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
