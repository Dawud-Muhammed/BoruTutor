import { usePage } from '@inertiajs/react';
import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useRef,
    useState,
} from 'react';
import type { PropsWithChildren } from 'react';
import type {
    connect,
    Disconnected,
    Live,
} from '@/components/notifications/push';
import { requestHeaders } from '@/lib/http';
import { status } from '@/routes/notifications';

type Counts = { unreadCount: number; unreadMessages: number };
type Status = Counts & { live: Live | null };
type Connection = 'connecting' | 'offline' | 'refresh' | 'live';
type State = Counts & {
    scope: string;
    connection: Connection;
    lost: boolean;
    revision: number;
    refresh: (notify?: boolean) => void;
    watch: (id: string | null) => void;
};
const Communication = createContext<State | null>(null);
export function useCommunication() {
    const value = useContext(Communication);
    if (!value) throw new Error('Missing communication provider');
    return value;
}

export function CommunicationProvider({ children }: PropsWithChildren) {
    const { auth, workspace, unreadCount } = usePage().props;
    const scope = String(auth.user?.id ?? '');
    const active = !!scope && !!workspace?.ready;
    const [counts, setCounts] = useState<Counts>({
        unreadCount,
        unreadMessages: 0,
    });
    const [lost, deny] = useState(false);
    const [revision, change] = useState(0);
    const [connection, state] = useState<Connection>('connecting');
    const [thread, watch] = useState<string | null>(null);
    const [socket, subscribe] = useState<ReturnType<typeof connect>>();
    const signal = useRef<(notify: boolean) => void>(() => {});
    const refresh = useCallback((notify = false) => signal.current(notify), []);
    useEffect(() => {
        if (socket && thread && !lost) return socket.watch(thread);
    }, [socket, thread, lost]);

    useEffect(() => {
        if (!active || lost) return;
        const abort = new AbortController();
        const tabs =
            typeof BroadcastChannel !== 'undefined'
                ? new BroadcastChannel('borututor.inbox.' + scope)
                : null;
        let timer: number | undefined;
        let pending: AbortController | undefined;
        let reconnecting = false,
            dirty = false,
            live = false;
        let failures = 0,
            last = 0;
        let identity = '';
        let push: ReturnType<typeof connect> | undefined;
        let previous: Disconnected | undefined;
        let socketTimer: number | undefined;
        let retryAt = 0,
            delay = 2000;
        function stop() {
            window.clearTimeout(socketTimer);
            identity = '';
            live = false;
            if (push) previous = push.stop();
            if (push && !abort.signal.aborted) subscribe(undefined);
            push = undefined;
        }
        // The transport's native retry can stall for a minute. Dispose the
        // old client and recheck this session before trying a fresh one.
        function retrySocket() {
            if (abort.signal.aborted || !identity) return;
            stop();
            if (document.hidden || !navigator.onLine) return;
            state('refresh');
            retryAt = performance.now() + delay;
            socketTimer = window.setTimeout(wake, delay);
            delay = Math.min(8000, delay * 2);
        }
        async function configure(config: Live | null) {
            if (
                document.hidden ||
                !navigator.onLine ||
                (config && performance.now() < retryAt)
            )
                return;
            const key = JSON.stringify(config);
            if (identity === key) return;
            stop();
            identity = key;
            if (!config) return;
            try {
                const { connect } =
                    await import('@/components/notifications/push');
                if (abort.signal.aborted || identity !== key) return;
                socketTimer = window.setTimeout(retrySocket, 6000);
                push = connect(
                    config,
                    scope,
                    requestHeaders,
                    wake,
                    (connected) => {
                        if (abort.signal.aborted || identity !== key) return;
                        if (!connected) {
                            if (live) retrySocket();
                            return;
                        }
                        window.clearTimeout(socketTimer);
                        delay = 2000;
                        live = true;
                        state('live');
                    },
                    previous,
                );
                previous = undefined;
                subscribe(push);
            } catch {
                retrySocket();
            }
        }
        function schedule(delay: number) {
            window.clearTimeout(timer);
            if (!document.hidden && navigator.onLine && !abort.signal.aborted)
                timer = window.setTimeout(check, delay);
        }
        function wake() {
            if (abort.signal.aborted) return;
            dirty = true;
            if (!pending)
                schedule(Math.max(80, 500 - (performance.now() - last)));
        }
        async function check() {
            if (
                pending ||
                document.hidden ||
                !navigator.onLine ||
                abort.signal.aborted
            )
                return;
            const probe = new AbortController();
            pending = probe;
            // The browser can report online before the first HTTP request
            // can get through. Allow one prompt retry for a transport failure.
            let retrySoon = reconnecting;
            reconnecting = false;
            const initial = !last && !dirty;
            dirty = false;
            try {
                const result = await fetch(status.url(), {
                    headers: { ...requestHeaders(), 'X-Inbox-Scope': scope },
                    credentials: 'same-origin',
                    cache: 'no-store',
                    redirect: 'error',
                    signal: AbortSignal.any([
                        abort.signal,
                        probe.signal,
                        AbortSignal.timeout(12000),
                    ]),
                });
                if (abort.signal.aborted || probe.signal.aborted) return;
                retrySoon = false;
                if ([401, 403, 409, 419, 423].includes(result.status)) {
                    stop();
                    setCounts({ unreadCount: 0, unreadMessages: 0 });
                    deny(true);
                    abort.abort();
                    return;
                }
                if (!result.ok) throw new Error();
                const current: Status = await result.json();
                if (
                    abort.signal.aborted ||
                    probe.signal.aborted ||
                    !navigator.onLine
                )
                    return;
                setCounts({
                    unreadCount: current.unreadCount,
                    unreadMessages: current.unreadMessages,
                });
                void configure(current.live);
                state(live ? 'live' : 'refresh');
                if (!initial) change((n) => n + 1);
                failures = 0;
            } catch {
                if (!abort.signal.aborted && !probe.signal.aborted) {
                    if (!retrySoon) failures++;
                    state('offline');
                }
            } finally {
                // A superseded read must not replace the new connection's timer.
                if (pending === probe && !abort.signal.aborted) {
                    pending = undefined;
                    last = performance.now();
                    if (retrySoon) schedule(1000);
                    else if (failures)
                        schedule(Math.min(120000, 5000 * 2 ** failures));
                    else schedule(dirty ? 500 : live ? 60000 : 20000);
                }
            }
        }
        function pause() {
            window.clearTimeout(timer);
            pending?.abort();
            pending = undefined;
            stop();
            retryAt = 0;
            delay = 2000;
        }
        function offline() {
            pause();
            state('offline');
        }
        function online() {
            reconnecting = true;
            failures = 0;
            wake();
        }
        function visible() {
            if (document.hidden) pause();
            else wake();
        }
        signal.current = (notify) => {
            if (notify) tabs?.postMessage('changed');
            wake();
        };
        if (tabs) tabs.onmessage = wake;
        window.addEventListener('online', online);
        window.addEventListener('offline', offline);
        window.addEventListener('focus', wake);
        document.addEventListener('visibilitychange', visible);
        if (navigator.onLine) schedule(0);
        else offline();
        return () => {
            abort.abort();
            window.clearTimeout(timer);
            signal.current = () => {};
            stop();
            tabs?.close();
            window.removeEventListener('online', online);
            window.removeEventListener('offline', offline);
            window.removeEventListener('focus', wake);
            document.removeEventListener('visibilitychange', visible);
        };
    }, [scope, active, lost]);
    return (
        <Communication.Provider
            value={{
                ...counts,
                scope,
                connection,
                lost,
                revision,
                refresh,
                watch,
            }}
        >
            {children}
        </Communication.Provider>
    );
}
