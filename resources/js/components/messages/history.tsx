import { ArrowDown, Check, Download } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { useCommunication } from '@/hooks/use-communication';
import { useLanguage } from '@/hooks/use-language';
import { localDate } from '@/lib/translations';
import { cn } from '@/lib/utils';
import { download } from '@/routes/messages';
import type { LabelKey } from '@/types/workspace';
import { request } from './transport';
import { seenByMe } from './timeline';
import type { Attachment, History } from './types';

type Access = { publicId: string; revoke: () => void };

function AttachmentLink({
    publicId,
    file,
    revoke,
    number,
}: Access & { file: Attachment; number: number }) {
    const { scope } = useCommunication();
    const { t, format } = useLanguage();
    const pending = useRef<AbortController | null>(null);
    const [busy, start] = useState(false);
    const [error, fail] = useState<LabelKey>();
    useEffect(() => () => pending.current?.abort(), []);
    async function save() {
        if (pending.current) return;
        const controller = new AbortController();
        pending.current = controller;
        start(true);
        fail(undefined);
        const { data, error } = await request<Blob>(
            download({ publicId, attachment: file.id }),
            scope,
            controller.signal,
        );
        if (controller.signal.aborted) return;
        pending.current = null;
        start(false);
        if (error === 'msgExpired') return revoke();
        if (!data) return fail(error);
        const link = document.createElement('a');
        link.href = URL.createObjectURL(data);
        link.download = 'BoruTutor-' + number + '.jpg';
        try {
            link.click();
        } finally {
            URL.revokeObjectURL(link.href);
        }
    }
    return (
        <div className="space-y-2">
            <Button
                variant="outline"
                className="max-w-full text-foreground"
                disabled={busy}
                data-test="thread-download"
                data-attachment={file.id}
                type="button"
                onClick={() => void save()}
            >
                <Download aria-hidden />
                <span>
                    {t(busy ? 'loading' : 'msgDownload')}{' '}
                    {format.number(number)} · JPEG ·{' '}
                    {format.number(Math.ceil(file.size / 1024))} KiB
                </span>
            </Button>
            {error && <p role="alert">{t(error)}</p>}
        </div>
    );
}

type Props = Access & {
    history: History;
    older: () => void;
    more: () => void;
    reading: boolean;
    mark: () => void;
    loading: boolean;
};

export function Timeline({
    history,
    older,
    more,
    mark,
    reading,
    loading,
    ...access
}: Props) {
    const { t, format } = useLanguage();
    const {
        preferences: { calendar },
    } = useAppearance();
    const { thread, items, readThrough } = history;
    const scroll = useRef<HTMLDivElement>(null);
    const atEnd = useRef(true);
    const position = useRef<{ first: string; last: string; height: number }>(
        null,
    );
    const [away, setAway] = useState(false);
    const [missed, setMissed] = useState(false);
    const first = items[0]?.id,
        last = items.at(-1)?.id;
    function latest() {
        const el = scroll.current;
        if (!el) return;
        el.scrollTop = el.scrollHeight;
        atEnd.current = true;
        setAway(false);
        setMissed(false);
        el.focus({ preventScroll: true });
    }

    useLayoutEffect(() => {
        const el = scroll.current;
        if (!el || !first || !last) return;
        const prior = position.current;
        if (!prior || (atEnd.current && prior.last !== last))
            el.scrollTop = el.scrollHeight;
        else if (prior.first !== first) {
            el.scrollTop += el.scrollHeight - prior.height;
            atEnd.current = false;
            setAway(true);
        } else if (prior.last !== last) setMissed(true);
        position.current = { first, last, height: el.scrollHeight };
    }, [first, last, calendar, t]);

    let day = '';
    return (
        <>
            <div className="flex flex-wrap items-center justify-between gap-2 border-y bg-muted/50 px-3 py-1.5">
                <span className="text-sm font-semibold">
                    {t('msgUnread', { count: thread.unread })}
                </span>
                {thread.unread > 0 && (
                    <Button
                        variant="outline"
                        type="button"
                        data-test="thread-read"
                        disabled={reading || !last}
                        onClick={() => {
                            scroll.current?.focus({ preventScroll: true });
                            mark();
                        }}
                    >
                        <Check aria-hidden />
                        {t('inboxRead')}
                    </Button>
                )}
            </div>
            <div
                ref={scroll}
                tabIndex={0}
                role="region"
                aria-label={t('msgHistory')}
                data-test="thread-history"
                className="h-[clamp(12rem,38dvh,32rem)] space-y-3 overflow-y-auto overscroll-y-contain p-[min(3vw,1rem)] [overflow-anchor:none] focus-visible:-outline-offset-4"
                onScroll={(event) => {
                    const el = event.currentTarget;
                    atEnd.current =
                        el.scrollHeight - el.scrollTop - el.clientHeight < 12;
                    setAway(!atEnd.current);
                    if (atEnd.current) setMissed(false);
                }}
            >
                {history.older && (
                    <div className="text-center">
                        <Button
                            variant="outline"
                            data-test="thread-older"
                            type="button"
                            aria-disabled={loading}
                            onClick={() => {
                                if (!loading) {
                                    if (position.current && scroll.current)
                                        position.current.height =
                                            scroll.current.scrollHeight;
                                    scroll.current?.focus({
                                        preventScroll: true,
                                    });
                                    older();
                                }
                            }}
                        >
                            {t(loading ? 'loading' : 'msgOlder')}
                        </Button>
                    </div>
                )}
                {!items.length && (
                    <p className="py-6 text-center text-muted-foreground">
                        {t('msgNoMessages')}
                    </p>
                )}
                <ol className="space-y-4">
                    {items.map((item) => {
                        const date = localDate(item.time)!.iso;
                        const heading = day !== date;
                        day = date;
                        const seen = seenByMe(item.id, readThrough);
                        return (
                            <li
                                key={item.id}
                                data-test="thread-row"
                                data-id={item.id}
                                data-mine={item.mine}
                            >
                                {heading && (
                                    <p className="mb-4 text-center text-sm font-semibold text-muted-foreground">
                                        <time dateTime={date}>
                                            {format.date(date, calendar, t)}
                                        </time>
                                    </p>
                                )}
                                <div
                                    className={cn(
                                        'w-fit max-w-[95%] space-y-1.5 rounded-2xl p-[min(3vw,0.875rem)] sm:max-w-[84%]',
                                        item.mine
                                            ? 'ms-auto rounded-se-sm bg-secondary'
                                            : 'rounded-ss-sm bg-muted',
                                    )}
                                >
                                    <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm">
                                        <strong className="text-link">
                                            <bdi>
                                                {item.mine
                                                    ? t('msgYou')
                                                    : item.sender ||
                                                      t('member')}
                                            </bdi>
                                        </strong>
                                        <time
                                            dateTime={item.time}
                                            className="text-muted-foreground"
                                        >
                                            {format.time(item.time)}
                                        </time>
                                    </div>
                                    {item.body && (
                                        <p
                                            className="whitespace-pre-wrap"
                                            translate="no"
                                            dir="auto"
                                        >
                                            {item.body}
                                        </p>
                                    )}
                                    {item.attachments.map((f, i) => (
                                        <AttachmentLink
                                            key={f.id}
                                            file={f}
                                            number={i + 1}
                                            {...access}
                                        />
                                    ))}
                                    <p className="text-xs font-medium text-muted-foreground">
                                        {t(
                                            item.mine
                                                ? 'msgSent'
                                                : seen
                                                  ? 'inboxSeen'
                                                  : 'inboxNew',
                                        )}
                                    </p>
                                </div>
                            </li>
                        );
                    })}
                </ol>
            </div>
            <div className="flex flex-wrap items-center justify-center gap-2">
                <span role="status" className="text-sm font-medium">
                    {(missed || history.newer) && t('msgNew')}
                </span>
                {history.newer || away ? (
                    <Button
                        variant="ghost"
                        type="button"
                        data-test="thread-latest"
                        onClick={() => {
                            latest();
                            if (history.newer) more();
                        }}
                    >
                        <ArrowDown aria-hidden />
                        {t(history.newer ? 'msgMore' : 'msgLatest')}
                    </Button>
                ) : null}
            </div>
        </>
    );
}
