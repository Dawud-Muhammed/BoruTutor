import assert from 'node:assert/strict';
import { setTimeout as pause } from 'node:timers/promises';
import { connection, request } from './message-runtime.mjs';

// Record event classes and timings only. Session-bound channels, signatures
// and socket IDs are used for the active checks and never exported.
export function observeEcho(page) {
    const changes = { inbox: 0, thread: 0, unsafe: 0, connections: 0 };
    let socketUrl,
        threadChannel,
        lastChange = 0,
        historyAt = 0;
    page.on('request', (r) => {
        if (r.url().endsWith('/history') && r.url().includes('/messages/'))
            historyAt = performance.now();
    });
    page.on('websocket', (socket) => {
        if (new URL(socket.url()).port !== '8087') return;
        socketUrl = socket.url();
        threadChannel = undefined;
        changes.connections++;
        socket.on('framereceived', ({ payload }) => {
            const frame = JSON.parse(payload);
            if (
                frame.event === 'pusher_internal:subscription_succeeded' &&
                frame.channel?.startsWith('private-thread.')
            )
                threadChannel = frame.channel;
            if (frame.event.startsWith('pusher')) return;
            if (
                frame.event !== 'changed' ||
                !/^private-(inbox|thread)\./.test(frame.channel) ||
                Object.keys(frame).some(
                    (k) => !['event', 'channel', 'data'].includes(k),
                ) ||
                !['{}', '[]'].includes(
                    JSON.stringify(
                        typeof frame.data === 'string'
                            ? JSON.parse(frame.data)
                            : frame.data,
                    ),
                )
            ) {
                changes.unsafe++;
                return;
            }
            if (frame.channel.startsWith('private-thread.')) changes.thread++;
            else changes.inbox++;
            // Several signals can be coalesced into one protected read.
            if (!lastChange) lastChange = performance.now();
        });
    });
    return {
        counts: () => ({ ...changes }),
        reset() {
            lastChange = 0;
            historyAt = 0;
        },
        latency() {
            assert.ok(
                lastChange > 0 && historyAt >= lastChange,
                'An Echo change preceded the protected history read',
            );
            return Math.round(historyAt - lastChange);
        },
        async subscribed(id) {
            await connection(page, 'live').waitFor();
            for (let i = 0; i < 100; i++) {
                if (threadChannel?.startsWith('private-thread.' + id + '.'))
                    return { url: socketUrl, channel: threadChannel };
                await pause(50);
            }
            assert.fail('No confirmed private thread subscription');
        },
    };
}

// Leave a separate authenticated browser socket subscribed, even if the UI
// cooperatively unsubscribes. An authorization check at delivery is essential.
export async function holdSubscription(page, wire, scope) {
    const accepted = await page.evaluate(
        async ({ url, channel, scope }) => {
            return new Promise((resolve) => {
                const socket = new WebSocket(url);
                const witness = (window.threadWitness = {
                    socket,
                    frames: 0,
                    held: false,
                });
                const timer = setTimeout(() => resolve(false), 5000);
                socket.onmessage = async ({ data }) => {
                    const frame = JSON.parse(data);
                    if (frame.event === 'pusher:connection_established') {
                        const key = document.cookie
                            .split('; ')
                            .find((c) => c.startsWith('XSRF-TOKEN='));
                        const result = await fetch('/broadcasting/auth', {
                            method: 'POST',
                            headers: {
                                Accept: 'application/json',
                                'Content-Type': 'application/json',
                                'X-Inbox-Scope': scope,
                                'X-XSRF-TOKEN': decodeURIComponent(
                                    key.slice('XSRF-TOKEN='.length),
                                ),
                            },
                            body: JSON.stringify({
                                socket_id: JSON.parse(frame.data).socket_id,
                                channel_name: channel,
                            }),
                        });
                        if (!result.ok) return resolve(false);
                        const { auth } = await result.json();
                        socket.send(
                            JSON.stringify({
                                event: 'pusher:subscribe',
                                data: { auth, channel },
                            }),
                        );
                    } else if (
                        frame.event === 'pusher_internal:subscription_succeeded'
                    ) {
                        witness.held = true;
                        clearTimeout(timer);
                        resolve(true);
                    } else if (frame.event === 'pusher:ping') {
                        socket.send(
                            JSON.stringify({ event: 'pusher:pong', data: {} }),
                        );
                    } else if (!frame.event.startsWith('pusher'))
                        witness.frames++;
                };
            });
        },
        { ...wire, scope },
    );
    assert.equal(accepted, true, 'Second browser socket authenticated');
    return async (minimum = 0) => {
        if (minimum)
            await page.waitForFunction(
                (n) => window.threadWitness.frames >= n,
                minimum,
            );
        const result = await page.evaluate(() => {
            const w = window.threadWitness;
            return {
                open: w.held && w.socket.readyState === WebSocket.OPEN,
                count: w.frames,
            };
        });
        assert.ok(result.open, 'Existing subscription must still be open');
        return result.count;
    };
}

export async function forbiddenChannel(page, channel, scope) {
    const response = await request(page, '/broadcasting/auth', scope, {
        socket_id: '523.125',
        channel_name: channel,
    });
    assert.equal(response.status(), 403, 'Unauthorised channel');
    return response.status();
}

// 127.0.0.1 serves the same isolated site, but the browser Origin is outside
// the explicit localhost allow-list. Verify actual receiver rejection.
export async function forbiddenOrigin(browser, url) {
    const page = await browser.newPage();
    try {
        await page.goto('http://127.0.0.1:8014/up');
        const result = await page.evaluate(
            (url) =>
                new Promise((resolve) => {
                    const socket = new WebSocket(url);
                    socket.onmessage = ({ data }) =>
                        resolve(JSON.parse(data).event);
                    socket.onclose = () => resolve('closed');
                    setTimeout(() => resolve('timeout'), 5000);
                }),
            url,
        );
        assert.ok(
            ['pusher:error', 'closed'].includes(result),
            'Disallowed origin refused',
        );
        return result;
    } finally {
        await page.close();
    }
}
