import { Link, router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import NotificationList from '@/components/notifications/list';
import type { Notice } from '@/components/notifications/list';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useLanguage } from '@/hooks/use-language';
import { requestHeaders } from '@/lib/http';
import { index, preview } from '@/routes/notifications';

type Preview = { items: Notice[]; unreadCount: number };

export default function NotificationButton() {
    const { t, format } = useLanguage();
    const { auth, unreadCount } = usePage().props;
    const actor = auth.user?.id;
    const revision = auth.user?.photoRevision;
    const last = useRef(revision);
    const [open, setOpen] = useState(false);
    const [result, setResult] = useState<Preview | null>(null);
    const [retry, setRetry] = useState(0);
    const [failed, setFailed] = useState(false);
    const description = useId();
    const title = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        if (last.current === revision) return;
        last.current = revision;
        // Refresh once after a local photo change. Opening the inbox always requests live data.
        const timer = window.setTimeout(
            () => router.reload({ only: ['unreadCount'] }),
            2000,
        );
        return () => window.clearTimeout(timer);
    }, [revision]);

    useEffect(() => {
        if (!open) return;
        const controller = new AbortController();
        async function load() {
            try {
                const response = await fetch(preview.url(), {
                    headers: {
                        ...requestHeaders(),
                        'X-Inbox-Scope': String(actor),
                    },
                    signal: controller.signal,
                    cache: 'no-store',
                    redirect: 'error',
                });
                if (!response.ok) throw new Error();
                const data: Preview = await response.json();
                if (controller.signal.aborted) return;
                setResult(data);
                router.replaceProp('unreadCount', data.unreadCount);
            } catch {
                if (!controller.signal.aborted) setFailed(true);
            }
        }
        void load();
        return () => controller.abort();
    }, [actor, open, retry]);

    function toggle(next: boolean) {
        setOpen(next);
        setResult(null);
        setFailed(false);
    }

    function afterRead(id: string | null, count: number) {
        setResult(
            (previous) =>
                previous && {
                    unreadCount: count,
                    items: previous.items.map((item) =>
                        id === null || item.id === id
                            ? { ...item, read: true }
                            : item,
                    ),
                },
        );
    }

    return (
        <Sheet open={open} onOpenChange={toggle}>
            <SheetTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="display-trigger min-w-max! gap-0.5"
                    data-test="notifications-button"
                    aria-label={t('notifications')}
                    aria-describedby={description}
                    title={t('notifications')}
                >
                    <Bell className="size-5" aria-hidden />
                    {unreadCount > 0 && (
                        <span
                            className="min-w-4 rounded-full bg-primary px-1 text-[0.6875rem] leading-tight font-bold whitespace-nowrap text-primary-foreground"
                            aria-hidden
                        >
                            {unreadCount > 9
                                ? format.number(9) + '+'
                                : format.number(unreadCount)}
                        </span>
                    )}
                </Button>
            </SheetTrigger>
            <span id={description} className="sr-only" role="status">
                {t('inboxUnread', { count: unreadCount })}
            </span>
            <SheetContent
                className="w-[min(95vw,27rem)] overflow-y-auto px-[min(5vw,1.25rem)] py-5 sm:max-w-md"
                data-test="notifications-preview"
                aria-describedby={undefined}
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    title.current?.focus();
                }}
            >
                <SheetTitle tabIndex={-1} ref={title} className="pr-12 text-xl">
                    {t('notifications')}
                </SheetTitle>
                {failed ? (
                    <div className="space-y-3">
                        <p role="alert">{t('failed')}</p>
                        <Button
                            variant="outline"
                            type="button"
                            onClick={() => {
                                title.current?.focus();
                                setFailed(false);
                                setRetry(retry + 1);
                            }}
                        >
                            {t('retry')}
                        </Button>
                    </div>
                ) : result ? (
                    <NotificationList
                        {...result}
                        close={() => toggle(false)}
                        afterRead={afterRead}
                    />
                ) : (
                    <p role="status">{t('loading')}</p>
                )}
                <Button asChild variant="secondary">
                    <Link
                        data-test="notifications-history"
                        className="shrink-0"
                        href={index()}
                        onClick={() => toggle(false)}
                    >
                        {t('inboxAll')}
                    </Link>
                </Button>
            </SheetContent>
        </Sheet>
    );
}
