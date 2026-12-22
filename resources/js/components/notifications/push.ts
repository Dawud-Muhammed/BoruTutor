import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

export type Live = {
    key: string;
    host: string;
    port: number;
    secure: boolean;
    channel: string;
};

export type Disconnected = { identity: string; client: Pusher };

// The socket only invalidates. A fresh protected HTTP read follows each
// subscription as well as every signal, closing the history / subscribe gap.
export function connect(
    config: Live,
    scope: string,
    requestHeaders: () => { 'X-XSRF-TOKEN': string },
    refresh: () => void,
    ready: (state: boolean) => void,
    previous?: Disconnected,
) {
    // Pusher keeps a registry of constructed clients. Reuse only the
    // disconnected transport for this exact account, session and endpoint.
    const identity = JSON.stringify([scope, config]);
    const client =
        previous?.identity === identity ? previous.client : undefined;
    let stopped = false;
    const echo = new Echo<'reverb'>({
        broadcaster: 'reverb',
        Pusher,
        client,
        key: config.key,
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: config.secure,
        enabledTransports: ['ws', 'wss'],
        enableStats: false,
        withoutInterceptors: true,
        channelAuthorization: {
            endpoint: '/broadcasting/auth',
            transport: 'ajax',
            headersProvider: () => ({
                Accept: 'application/json',
                'X-Inbox-Scope': scope,
                'X-XSRF-TOKEN': requestHeaders()['X-XSRF-TOKEN'],
            }),
        },
    });
    const off = echo.connector.onConnectionChange((state) => {
        // Pusher emits "connecting" before it creates its retry transport.
        // Let that transition finish so disconnect can cancel the runner.
        if (state !== 'connected')
            queueMicrotask(() => {
                if (!stopped) ready(false);
            });
    });
    echo.private(config.channel)
        .listen('.changed', refresh)
        .subscribed(() => {
            ready(true);
            refresh();
        })
        .error(() => {
            ready(false);
            refresh();
        });
    client?.connect();
    return {
        watch(id: string) {
            if (stopped) return;
            const name =
                'thread.' + id + '.' + config.channel.slice('inbox.'.length);
            const channel = echo.private(name);
            channel
                .listen('.changed', refresh)
                .subscribed(refresh)
                .error(refresh);
            return () => {
                if (stopped) return;
                channel.subscription.unbind();
                echo.leave(name);
            };
        },
        stop(): Disconnected | undefined {
            if (stopped) return;
            stopped = true;
            off();
            const pusher = echo.connector.pusher;
            for (const channel of pusher.allChannels()) channel.unbind();
            echo.leaveAllChannels();
            echo.disconnect();
            // A pending authorization may still hold a cancelled channel.
            // Never let a late response act on the next socket.
            if (!pusher.allChannels().length)
                return { identity, client: pusher };
        },
    };
}
