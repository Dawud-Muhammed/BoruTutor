import { ArrowDown, Check } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import { localDate } from '@/lib/translations';
import { cn } from '@/lib/utils';
import { seenByMe } from './timeline';
import { AttachmentLink, type Access } from './attachment';
import type { History } from './types';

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
    const position = useRef<{ first: string; last: string }>(null);
    const anchor = useRef<{ bubble: HTMLElement; top: number }>(null);
    const [away, setAway] = useState(false);
    const [missed, setMissed] = useState(false);
    const first = items[0]?.id,
        last = items.at(-1)?.id;
    const [initial] = useState(() => BigInt(last ?? 0));

    function latest() {
        const el = scroll.current;
        if (!el) return;
        el.focus({ preventScroll: true });
        // The scroll region's CSS honors both reduced motion settings.
        el.scrollTo({ top: el.scrollHeight });
        if (history.newer) more();
    }

    useLayoutEffect(() => {
        const el = scroll.current;
        if (!el || !first || !last) return;
        const prior = position.current;
        if (!prior) el.scrollTo({ top: el.scrollHeight, behavior: 'instant' });
        else if (prior.first !== first && anchor.current) {
            // Compare the actual bubble, excluding date dividers and any
            // replies that arrived independently at the other end.
            const { bubble, top } = anchor.current;
            el.scrollBy({ top: bubble.offsetTop - top, behavior: 'instant' });
            anchor.current = null;
            atEnd.current = false;
            setAway(true);
            if (prior.last !== last) setMissed(true);
        } else if (prior.last !== last) {
            if (atEnd.current) el.scrollTo({ top: el.scrollHeight });
            else setMissed(true);
        }
        position.current = { first, last };
    }, [first, last]);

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
                className="message-log relative h-[clamp(12rem,38dvh,32rem)] space-y-3 overflow-y-auto overscroll-y-contain p-[min(3vw,1rem)] [overflow-anchor:none] focus-visible:-outline-offset-4"
                onScroll={(event) => {
                    const el = event.currentTarget;
                    const remaining =
                        el.scrollHeight - el.scrollTop - el.clientHeight;
                    atEnd.current = remaining < 12;
                    setAway(remaining >= 2);
                    if (remaining < 2) setMissed(false);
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
                                    const bubble =
                                        scroll.current?.querySelector<HTMLElement>(
                                            '[data-bubble]',
                                        );
                                    if (bubble)
                                        anchor.current = {
                                            bubble,
                                            top: bubble.offsetTop,
                                        };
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
                                className={
                                    BigInt(item.id) > initial
                                        ? 'message-arrival'
                                        : undefined
                                }
                            >
                                {heading && (
                                    <p className="mb-4 flex items-center gap-3 text-center text-sm font-medium text-muted-foreground before:h-px before:flex-1 before:bg-border after:h-px after:flex-1 after:bg-border">
                                        <time dateTime={date}>
                                            {format.date(date, calendar, t)}
                                        </time>
                                    </p>
                                )}
                                <div
                                    data-bubble
                                    className={cn(
                                        'w-fit max-w-[95%] space-y-2 rounded-2xl p-[min(3vw,1rem)] sm:max-w-[84%]',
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
                                            className="leading-relaxed whitespace-pre-wrap"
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
            <div className="flex min-h-11 flex-wrap items-center justify-center gap-2 px-3">
                <span role="status" className="sr-only">
                    {(missed || history.newer) && t('msgNew')}
                </span>
                {history.newer || away ? (
                    <Button
                        variant={missed ? 'secondary' : 'ghost'}
                        type="button"
                        data-test="thread-latest"
                        onClick={latest}
                    >
                        <ArrowDown aria-hidden />
                        {t(
                            history.newer
                                ? 'msgMore'
                                : missed
                                  ? 'msgNew'
                                  : 'msgLatest',
                        )}
                    </Button>
                ) : null}
            </div>
        </>
    );
}
