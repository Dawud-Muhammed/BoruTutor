import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    RefreshCw,
    Radio,
    CloudOff,
    RefreshCcw,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Conversation } from '@/components/messages/conversation';
import { Start, Threads } from '@/components/messages/directory';
import { Button } from '@/components/ui/button';
import { Frame } from '@/components/workspace/presentation';
import { useCommunication } from '@/hooks/use-communication';
import { useLanguage } from '@/hooks/use-language';
import { index } from '@/routes/messages';

const states = {
    connecting: 'msgConnecting',
    offline: 'offline',
    live: 'msgLive',
    refresh: 'msgRefresh',
} as const;

function Updates() {
    const { t } = useLanguage();
    const { connection, refresh, lost } = useCommunication();
    const Icon =
        connection === 'live'
            ? Radio
            : connection === 'offline'
              ? CloudOff
              : RefreshCcw;
    if (lost) return null;
    return (
        <div data-live-workspace className="flex flex-wrap items-center gap-3">
            <span
                role="status"
                className="motion-select inline-flex items-center gap-2 text-sm font-medium text-muted-foreground data-[state=live]:text-success data-[state=offline]:text-destructive-foreground"
                data-test="thread-connection"
                data-state={connection}
            >
                <Icon className="size-4 shrink-0" aria-hidden />
                {t(states[connection])}
            </span>
            <Button
                variant="outline"
                type="button"
                data-test="thread-refresh"
                onClick={() => refresh()}
            >
                <RefreshCw aria-hidden />
                {t('msgReload')}
            </Button>
        </div>
    );
}

export default function Messages({ publicId }: { publicId?: string }) {
    const { t } = useLanguage();
    const { refresh, lost } = useCommunication();
    const [revoked, set] = useState<string>();
    const feedback = useRef<HTMLDivElement>(null);
    const active = publicId && revoked !== publicId && !lost;
    const revoke = useCallback(() => {
        set(publicId);
        refresh();
    }, [publicId, refresh]);
    useEffect(() => {
        if (lost || revoked) feedback.current?.focus();
    }, [lost, revoked]);
    return (
        <Frame title={t('msgTitle')} tools={<Updates />}>
            {(lost || revoked) && (
                <div
                    tabIndex={-1}
                    ref={feedback}
                    role="alert"
                    data-test="thread-revoked"
                    className="space-y-3 rounded-xl border bg-card p-4 font-semibold text-destructive-foreground"
                >
                    <p>{t('msgExpired')}</p>
                    {lost && (
                        <Button
                            variant="outline"
                            type="button"
                            onClick={() => window.location.reload()}
                        >
                            {t('msgReload')}
                        </Button>
                    )}
                </div>
            )}
            {!lost && (
                <div className="@container">
                    <div className="grid items-start gap-5 @min-[48rem]:grid-cols-[minmax(15rem,30%)_minmax(0,1fr)]">
                        <div
                            className={
                                active ? 'hidden @min-[48rem]:block' : 'min-w-0'
                            }
                        >
                            <Threads
                                selected={publicId}
                                revoked={revoked}
                                revoke={revoke}
                            />
                        </div>
                        {active ? (
                            <div className="min-w-0 space-y-2">
                                <Link
                                    href={index.url()}
                                    data-test="thread-back"
                                    className="action-link inline-flex min-h-11 items-center gap-1 hyphens-auto @max-[12rem]:text-sm @min-[48rem]:hidden"
                                >
                                    <ArrowLeft
                                        aria-hidden
                                        className="size-4 shrink-0 @max-[12rem]:size-3"
                                    />
                                    {t('msgThreads')}
                                </Link>
                                <Conversation
                                    key={publicId}
                                    publicId={publicId}
                                    revoke={revoke}
                                />
                            </div>
                        ) : (
                            <Start />
                        )}
                    </div>
                </div>
            )}
        </Frame>
    );
}
