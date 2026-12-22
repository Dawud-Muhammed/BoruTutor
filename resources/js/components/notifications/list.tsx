import { index as bookings } from '@/routes/bookings';
import { router } from '@inertiajs/react';
import { ArrowUpRight, Check, CheckCheck } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { Timestamp } from '@/components/shared/timestamp';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import { useCommunication } from '@/hooks/use-communication';
import { inboxHeaders } from './use-inbox';
import { all, read } from '@/routes/notifications';
import { edit } from '@/routes/profile';
import type { LabelKey } from '@/types/workspace';

export type Notice = {
    id: string;
    title: LabelKey;
    time: string;
    read: boolean;
};
function destination(title?: LabelKey) {
    if (title === 'inboxMessageNew')
        return { url: '/messages', label: 'msgTitle' } as const;
    if (title?.startsWith('inboxBooking'))
        return { url: bookings.url(), label: 'bkTitle' } as const;
    if (title?.startsWith('inboxAgreement'))
        return { url: '/agreements', label: 'agTitle' } as const;
    if (title?.startsWith('inboxRequest'))
        return { url: '/requests', label: 'rqTitle' } as const;
    if (title?.startsWith('inboxGuardian'))
        return { url: '/family', label: 'participantFamily' } as const;
    if (title?.startsWith('inboxGroup') || title === 'inboxConcernReported')
        return { url: '/groups', label: 'participantGroups' } as const;
    if (title?.startsWith('inboxObservation'))
        return {
            url: '/observation',
            label: 'participantObservation',
        } as const;
    if (title?.startsWith('inboxBasic'))
        return { url: '/profile', label: 'prHistory' } as const;
    if (title?.startsWith('inboxTutor'))
        return { url: '/profile/tutor', label: 'prHistory' } as const;
    return { url: edit.url(), label: 'inboxProfile' } as const;
}

type Props = {
    items: Notice[];
    through?: string;
    filtered?: boolean;
    unreadCount: number;
    close?: () => void;
    afterRead: () => void;
};

export default function NotificationList({
    items,
    through,
    filtered,
    unreadCount,
    close,
    afterRead,
}: Props) {
    const { t } = useLanguage();
    const { scope, refresh } = useCommunication();
    const prefix = useId();
    const request = useRef<AbortController | null>(null);
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);
    useEffect(() => () => request.current?.abort(), []);

    async function mark(id: string | null, open = false) {
        if (request.current) return;
        const controller = new AbortController();
        request.current = controller;
        setBusy(true);
        setFailed(false);
        const route = id === null ? all() : read(id);
        try {
            const response = await fetch(route.url, {
                method: route.method.toUpperCase(),
                headers: inboxHeaders(scope),
                body: id === null ? JSON.stringify({ through }) : undefined,
                cache: 'no-store',
                redirect: 'error',
                signal: AbortSignal.any([
                    controller.signal,
                    AbortSignal.timeout(12000),
                ]),
            });
            if (!response.ok) throw new Error();
            const { destination: target }: { destination?: string } =
                await response.json();
            if (controller.signal.aborted) return;
            afterRead();
            refresh(true);
            if (open) {
                close?.();
                const title = items.find((item) => item.id === id)?.title;
                const url =
                    target && /^\/messages\/[a-f0-9-]{36}$/u.test(target)
                        ? target
                        : destination(title).url;
                router.visit(url);
            }
        } catch {
            if (!controller.signal.aborted) setFailed(true);
        } finally {
            request.current = null;
            setBusy(false);
        }
    }

    return (
        <div className="space-y-4" aria-busy={busy}>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p
                    className="text-sm font-semibold"
                    role="status"
                    aria-atomic="true"
                >
                    {t('inboxUnread', { count: unreadCount })}
                </p>
                {items.length > 0 && !filtered && !!through && (
                    <Button
                        type="button"
                        variant="outline"
                        data-test="notifications-read-all"
                        aria-disabled={busy || !unreadCount}
                        className="aria-disabled:text-muted-foreground"
                        onClick={() => unreadCount && void mark(null)}
                    >
                        <CheckCheck aria-hidden />
                        {t('inboxReadAll')}
                    </Button>
                )}
            </div>
            {failed && (
                <p role="alert" className="text-sm text-destructive-foreground">
                    {t('failed')}
                </p>
            )}
            {!items.length ? (
                <p className="workspace-surface p-6 text-center text-muted-foreground">
                    {t(filtered ? 'empty' : 'inboxEmpty')}
                </p>
            ) : (
                <ul className="workspace-surface @container divide-y">
                    {items.map((item) => (
                        <li
                            key={item.id}
                            data-test="notification-item"
                            data-read={item.read}
                            className="notice-row motion-select motion-enter grid min-w-0 gap-3 p-4 first:rounded-t-xl last:rounded-b-xl"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
                                <span
                                    className={
                                        item.read
                                            ? ''
                                            : 'rounded-md bg-secondary px-2 py-1 font-semibold text-link'
                                    }
                                >
                                    {t(item.read ? 'inboxSeen' : 'inboxNew')}
                                </span>
                                <span id={prefix + item.id + '-time'}>
                                    <Timestamp value={item.time} />
                                </span>
                            </div>
                            <button
                                type="button"
                                data-test="notification-open"
                                id={prefix + item.id}
                                aria-describedby={prefix + item.id + '-time'}
                                aria-disabled={busy}
                                onClick={() => void mark(item.id, true)}
                                className="grid min-h-11 gap-1 text-start"
                            >
                                <span className="action-link flex items-start justify-between gap-1">
                                    {t(item.title)}{' '}
                                    <ArrowUpRight
                                        className="mt-0.5 size-5 shrink-0"
                                        aria-hidden
                                    />
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {t(destination(item.title).label)}
                                </span>
                            </button>
                            {!item.read && (
                                <Button
                                    variant="ghost"
                                    type="button"
                                    data-test="notification-read"
                                    aria-describedby={`${prefix}${item.id} ${prefix}${item.id}-time`}
                                    aria-disabled={busy}
                                    className="justify-self-start text-link"
                                    onClick={() => {
                                        document
                                            .getElementById(prefix + item.id)
                                            ?.focus();
                                        void mark(item.id);
                                    }}
                                >
                                    <Check aria-hidden />
                                    {t('inboxRead')}
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
