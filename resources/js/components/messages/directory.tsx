import { Link } from '@inertiajs/react';
import { ArrowUpRight, MessagesSquare, Users } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Pagination } from '@/components/discovery/pagination';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { useCommunication } from '@/hooks/use-communication';
import { useLanguage } from '@/hooks/use-language';
import { cn } from '@/lib/utils';
import { contexts, listing, show } from '@/routes/messages';
import type { LabelKey } from '@/types/workspace';
import { BookingReference, MessageEntry } from './entry';
import { request } from './transport';
import { kinds } from './types';
import type { Context, Listing, Thread } from './types';

function useRows<T>(
    action: typeof contexts | typeof listing,
    received?: (page: Listing<T>) => void,
) {
    const { scope, revision, refresh } = useCommunication();
    const [page, go] = useState(1);
    const [rows, set] = useState<Listing<T>>();
    const [error, fail] = useState<LabelKey>();
    useEffect(() => {
        const controller = new AbortController();
        void request<Listing<T>>(action(), scope, controller.signal, {
            page,
        }).then(({ data, error }) => {
            if (controller.signal.aborted) return;
            if (data || error === 'msgExpired') set(data);
            if (data) received?.(data);
            fail(error);
        });
        return () => controller.abort();
    }, [scope, action, revision, page, received]);
    const { t } = useLanguage();
    const feedback = error ? (
        <div role="alert" className="space-y-2 p-3">
            <p>{t(error)}</p>
            <Button type="button" variant="outline" onClick={() => refresh()}>
                {t('retry')}
            </Button>
        </div>
    ) : !rows || rows.page !== page ? (
        <p role="status" className="p-3">
            {t('loading')}
        </p>
    ) : null;
    return { rows, go, feedback };
}

function ThreadLink({
    thread,
    selected,
}: {
    thread: Thread;
    selected: boolean;
}) {
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const Icon =
        thread.kind === 'group' || thread.kind === 'family'
            ? Users
            : MessagesSquare;
    return (
        <Link
            data-test="thread-link"
            data-id={thread.publicId}
            data-unread={thread.unread}
            href={show.url(thread.publicId)}
            aria-current={selected ? 'page' : undefined}
            className={cn(
                'motion-select grid gap-1.5 rounded-lg border-s-4 border-transparent p-3 text-sm hover:bg-muted focus-visible:-outline-offset-4',
                selected && 'border-link bg-secondary text-link',
            )}
        >
            <span className="flex flex-wrap items-center justify-between gap-2">
                <span className="inline-flex flex-wrap items-center gap-1 font-medium text-muted-foreground">
                    <Icon aria-hidden className="size-4 shrink-0" />
                    {t(kinds[thread.kind])}
                    <BookingReference link={thread.context} />
                </span>
                {thread.unread > 0 && (
                    <span className="rounded-md bg-primary px-2 py-0.5 text-xs font-bold text-primary-foreground">
                        <span aria-hidden>{format.number(thread.unread)}</span>
                        <span className="sr-only">
                            {t('msgUnread', { count: thread.unread })}
                        </span>
                    </span>
                )}
            </span>
            <strong
                className={
                    thread.unread
                        ? 'text-lg font-semibold'
                        : 'text-lg font-medium'
                }
            >
                <bdi>{thread.title}</bdi>
            </strong>
            {thread.name && <bdi>{thread.name}</bdi>}
            <span className="text-muted-foreground">
                {thread.lastAt && (
                    <time dateTime={thread.lastAt}>
                        {format.relative(new Date(thread.lastAt), calendar, t)}
                    </time>
                )}
                {!thread.canSend && ' · ' + t('msgArchive')}
            </span>
        </Link>
    );
}

export function Threads({
    selected,
    revoked,
    revoke,
}: {
    selected?: string;
    revoked?: string;
    revoke: () => void;
}) {
    const verify = useCallback(
        (page: Listing<Thread>) => {
            // A complete, fresh directory is an independent permission check
            // even when an older, previously authorized history read is stalled.
            if (
                selected &&
                selected !== revoked &&
                page.page === 1 &&
                page.last === 1 &&
                !page.items.some((thread) => thread.publicId === selected)
            )
                revoke();
        },
        [selected, revoked, revoke],
    );
    const { rows, go, feedback } = useRows<Thread>(listing, verify);
    const { t } = useLanguage();
    const items = rows?.items.filter((row) => row.publicId !== revoked);
    return (
        <section className="min-w-0 space-y-2">
            <h2 className="workspace-heading px-1">{t('msgThreads')}</h2>
            {feedback}
            {rows && (
                <>
                    <ul className="workspace-surface max-h-[68dvh] divide-y overflow-y-auto p-1">
                        {items?.map((thread) => (
                            <li key={thread.publicId}>
                                <ThreadLink
                                    thread={thread}
                                    selected={selected === thread.publicId}
                                />
                            </li>
                        ))}
                        {!items?.length && (
                            <li className="p-4 text-muted-foreground">
                                {t('msgNone')}
                            </li>
                        )}
                    </ul>
                    <Pagination
                        label={t('msgThreads')}
                        page={rows.page}
                        last={rows.last}
                        go={go}
                    />
                </>
            )}
        </section>
    );
}

export function Start() {
    const { rows, go, feedback } = useRows<Context>(contexts);
    const { t } = useLanguage();
    return (
        <section className="workspace-surface space-y-3 p-[min(4vw,1.25rem)]">
            <h2 className="workspace-heading">{t('msgStart')}</h2>
            <p className="max-w-prose text-muted-foreground">
                {t('msgBoundary')}
            </p>
            {feedback}
            {rows && (
                <>
                    <ul className="divide-y">
                        {rows.items.map((row) => (
                            <li
                                key={row.kind + row.context}
                                className="flex flex-wrap items-center justify-between gap-3 py-3"
                            >
                                <div
                                    className="min-w-0 flex-1 basis-48"
                                    id={row.kind + row.context}
                                >
                                    <p className="text-sm font-semibold text-link">
                                        {t(kinds[row.kind])}
                                        <BookingReference link={row.link} />
                                    </p>
                                    <h3 className="mt-1 text-lg font-semibold">
                                        <bdi>{row.title}</bdi>
                                    </h3>
                                    {row.name && (
                                        <p className="text-sm">
                                            <bdi>{row.name}</bdi>
                                        </p>
                                    )}
                                    {row.link && (
                                        <Link
                                            className="action-link inline-flex min-h-11 items-center gap-1 text-sm"
                                            href={row.link}
                                        >
                                            {t('details')}
                                            <ArrowUpRight
                                                className="size-4 shrink-0"
                                                aria-hidden
                                            />
                                        </Link>
                                    )}
                                </div>
                                <MessageEntry
                                    source={row}
                                    description={row.kind + row.context}
                                />
                            </li>
                        ))}
                        {!rows.items.length && (
                            <li className="text-sm text-muted-foreground">
                                {t('msgNoContext')}
                            </li>
                        )}
                    </ul>
                    <Pagination
                        label={t('msgStart')}
                        page={rows.page}
                        last={rows.last}
                        go={go}
                    />
                </>
            )}
        </section>
    );
}
