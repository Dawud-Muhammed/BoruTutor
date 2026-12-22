import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useCommunication } from '@/hooks/use-communication';
import { useLanguage } from '@/hooks/use-language';
import { timeZone } from '@/lib/localization.json';
import { show as group } from '@/routes/groups';
import { history, read } from '@/routes/messages';
import type { LabelKey } from '@/types/workspace';
import { Composer } from './composer';
import { BookingReference } from './entry';
import { Timeline } from './history';
import { merge } from './timeline';
import { request } from './transport';
import { kinds } from './types';
import type { History } from './types';

export function Conversation({
    publicId,
    revoke,
}: {
    publicId: string;
    revoke: () => void;
}) {
    const { t } = useLanguage();
    const { scope, refresh, revision, watch } = useCommunication();
    const [result, set] = useState<History>();
    const [error, fail] = useState<LabelKey>();
    const [loading, load] = useState(false);
    const [reading, mark] = useState(false);
    const current = useRef<History | undefined>(undefined);
    const active = useRef<AbortController | null>(null);
    const previous = useRef<AbortController | null>(null);
    const requested = useRef(false);
    const marking = useRef<AbortController | null>(null);
    const allowed = !!result;
    useEffect(() => {
        if (!allowed) return;
        watch(publicId);
        return () => watch(null);
    }, [publicId, allowed, watch]);
    useEffect(
        () => () => {
            active.current?.abort();
            active.current = null;
            previous.current?.abort();
            marking.current?.abort();
        },
        [],
    );

    // A slow read of older rows must not block a fresh permission check on
    // reconnect or a live membership change. Bound each direction to one read.
    async function earlier() {
        const before = current.current?.items[0]?.id;
        if (!before || previous.current) return;
        const controller = new AbortController();
        previous.current = controller;
        load(true);
        const { data, error } = await request<History>(
            history(publicId),
            scope,
            controller.signal,
            { before },
        );
        if (controller.signal.aborted) return;
        previous.current = null;
        load(false);
        if (error === 'msgExpired') return revoke();
        if (!data) return fail(error);
        current.current = merge(current.current, data, true);
        set(current.current);
    }

    const update = useCallback(async () => {
        requested.current = true;
        if (active.current) return;
        const controller = new AbortController();
        active.current = controller;
        let catchUpPages = 0;
        while (requested.current) {
            requested.current = false;
            const { data, error } = await request<History>(
                history(publicId),
                scope,
                controller.signal,
                { after: current.current?.items.at(-1)?.id },
            );
            if (controller.signal.aborted) return;
            if (error === 'msgExpired') return revoke();
            fail(error);
            if (data) {
                current.current = merge(current.current, data, false);
                set(current.current);
                // Leave large backlogs to Load more and future updates.
                if (data.newer && ++catchUpPages < 3) requested.current = true;
            }
        }
        active.current = null;
    }, [scope, publicId, revoke]);

    useEffect(() => {
        void update();
    }, [update, revision]);

    async function readLatest() {
        const message = result?.items.at(-1)?.id;
        if (!message || marking.current) return;
        const controller = new AbortController();
        marking.current = controller;
        mark(true);
        const { error } = await request(
            read(publicId),
            scope,
            controller.signal,
            { message },
        );
        if (controller.signal.aborted) return;
        mark(false);
        marking.current = null;
        if (error === 'msgExpired') return revoke();
        if (error) return fail(error);
        refresh(true);
    }
    return (
        <section
            data-test="thread-active"
            data-id={publicId}
            data-read-through={result?.readThrough}
            data-unread={result?.thread.unread}
            className="workspace-surface"
        >
            {error && (
                <div role="alert" className="space-y-2 p-3">
                    <p>{t(error)}</p>
                    <Button
                        variant="outline"
                        type="button"
                        onClick={() => void update()}
                    >
                        {t('retry')}
                    </Button>
                </div>
            )}
            {!result && !error && (
                <p role="status" className="p-4">
                    {t('loading')}
                </p>
            )}
            {result && (
                <>
                    <div className="flex flex-wrap items-start justify-between gap-3 p-[min(4vw,1.25rem)]">
                        <div>
                            <p className="text-sm font-semibold text-link">
                                {t(kinds[result.thread.kind])}
                                <BookingReference
                                    link={result.thread.context}
                                />
                            </p>
                            <h2 className="workspace-heading">
                                <bdi>{result.thread.title}</bdi>
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {result.thread.name && (
                                    <>
                                        <bdi>{result.thread.name}</bdi> ·{' '}
                                    </>
                                )}
                                {timeZone}
                            </p>
                        </div>
                        {result.thread.context && (
                            <Link
                                href={result.thread.context}
                                className="action-link inline-flex min-h-11 items-center gap-1 text-sm"
                            >
                                {t(
                                    ['invitation', 'proposal'].includes(
                                        result.thread.kind,
                                    )
                                        ? 'rqTitle'
                                        : 'bkTitle',
                                )}
                                <ArrowUpRight
                                    className="size-4 shrink-0"
                                    aria-hidden
                                />
                            </Link>
                        )}
                        {result.thread.group && (
                            <a
                                data-test="thread-concern"
                                href={
                                    group.url(result.thread.group) + '#concerns'
                                }
                                className="action-link inline-flex min-h-11 items-center gap-1 text-sm"
                            >
                                {t('sgConcern')}
                                <ArrowUpRight
                                    className="size-4 shrink-0"
                                    aria-hidden
                                />
                            </a>
                        )}
                    </div>
                    <Timeline
                        publicId={publicId}
                        revoke={revoke}
                        history={result}
                        older={() => void earlier()}
                        loading={loading}
                        reading={reading}
                        mark={() => void readLatest()}
                        more={() => void update()}
                    />
                    {result.thread.canSend ? (
                        <Composer
                            publicId={publicId}
                            revoke={revoke}
                            sent={() => refresh(true)}
                        />
                    ) : (
                        <p className="border-t p-4">{t('msgArchive')}</p>
                    )}
                </>
            )}
        </section>
    );
}
