import { Link, usePage } from '@inertiajs/react';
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
import { useCommunication } from '@/hooks/use-communication';
import { useInbox } from './use-inbox';
import { index, preview } from '@/routes/notifications';

type Preview = { items: Notice[]; unreadCount: number; through?: string };

export default function NotificationButton() {
    const { t, format } = useLanguage();
    const { auth } = usePage().props;
    const { unreadCount, refresh } = useCommunication();
    const revision = auth.user?.photoRevision;
    const last = useRef(revision);
    const [open, setOpen] = useState(false);
    const {
        data: result,
        failed,
        reload,
    } = useInbox<Preview>(open ? preview.url() : null);
    const description = useId();
    const title = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        if (last.current === revision) return;
        last.current = revision;
        // Refresh once after a local photo change. Opening the inbox always requests live data.
        const timer = window.setTimeout(() => refresh(), 2000);
        return () => window.clearTimeout(timer);
    }, [revision, refresh]);

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="display-trigger min-w-max! gap-0.5"
                    data-test="notifications-button"
                    data-unread={unreadCount}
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
                                reload();
                            }}
                        >
                            {t('retry')}
                        </Button>
                    </div>
                ) : result ? (
                    <NotificationList
                        {...result}
                        close={() => setOpen(false)}
                        afterRead={reload}
                    />
                ) : (
                    <p role="status">{t('loading')}</p>
                )}
                <Button asChild variant="secondary">
                    <Link
                        data-test="notifications-history"
                        className="shrink-0"
                        href={index()}
                        onClick={() => setOpen(false)}
                    >
                        {t('inboxAll')}
                    </Link>
                </Button>
            </SheetContent>
        </Sheet>
    );
}
