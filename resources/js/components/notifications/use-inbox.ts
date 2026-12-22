import { useCallback, useEffect, useRef, useState } from 'react';
import { useCommunication } from '@/hooks/use-communication';
import { requestHeaders } from '@/lib/http';

export function inboxHeaders(scope: string) {
    return { ...requestHeaders(), 'X-Inbox-Scope': scope };
}

export function useInbox<T>(url: string | null, initial?: T) {
    const { scope, lost, revision } = useCommunication();
    const [result, set] = useState<{
        url: string | null;
        data?: T;
        failed?: boolean;
    }>({ url, data: initial });
    const [attempt, retry] = useState(0);
    const reload = useCallback(() => retry((n) => n + 1), []);
    const last = useRef(url);
    useEffect(() => {
        if (!url || lost) {
            last.current = null;
            set({ url: null });
            return;
        }
        if (last.current !== url || attempt)
            set((previous) =>
                previous.url === url && !previous.failed ? previous : { url },
            );
        last.current = url;
        const controller = new AbortController();
        async function load() {
            try {
                const response = await fetch(url!, {
                    headers: inboxHeaders(scope),
                    signal: AbortSignal.any([
                        controller.signal,
                        AbortSignal.timeout(12000),
                    ]),
                    cache: 'no-store',
                    redirect: 'error',
                });
                if (!response.ok) throw new Error();
                const data: T = await response.json();
                if (!controller.signal.aborted) set({ url, data });
            } catch {
                if (!controller.signal.aborted) set({ url, failed: true });
            }
        }
        void load();
        return () => controller.abort();
    }, [scope, lost, url, revision, attempt]);
    return {
        data: !lost && result.url === url ? result.data : undefined,
        failed: lost || (!!result.failed && result.url === url),
        reload,
    };
}
