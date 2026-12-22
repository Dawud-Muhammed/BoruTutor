import assert from 'node:assert/strict';
import { test } from 'node:test';
import Pusher from 'pusher-js';
import { connect } from '../../resources/js/components/notifications/push.ts';

const live = {
    host: '127.0.0.1',
    port: 8087,
    secure: false,
    key: 'test',
    channel: 'inbox.first',
};
const headers = () => ({ 'X-XSRF-TOKEN': 'test' });
const noop = () => {};

// Exercise the real channel and callback registries without network access.
await test('Reconnect reuses one client and only the current listeners', async (t) => {
    t.mock.method(Pusher.prototype, 'connect', noop);
    const old = t.mock.fn();
    const first = connect(live, '7', headers, old, old);
    const leave = first.watch('example');
    const client = Pusher.instances.at(-1);
    const prior = client.channel('private-thread.example.first');
    prior.emit('changed', {});
    assert.equal(old.mock.callCount(), 1);
    client.connection.emit('state_change', {});
    const paused = first.stop();
    assert.equal(client.allChannels().length, 0);
    const incoming = t.mock.fn();
    const second = connect(live, '7', headers, incoming, noop, paused);
    second.watch('example');
    leave();
    prior.emit('changed', {});
    await Promise.resolve();
    assert.equal(old.mock.callCount(), 1);
    assert.equal(Pusher.instances.at(-1), client);
    assert.equal(client.allChannels().length, 2);
    client.channel('private-thread.example.first').emit('changed', {});
    assert.equal(incoming.mock.callCount(), 1);
    second.stop();
    assert.equal(client.allChannels().length, 0);
});

await test('Different users, sessions and endpoints start clean', (t) => {
    t.mock.method(Pusher.prototype, 'connect', noop);
    for (const [config, scope] of [
        [live, '8'],
        [{ ...live, channel: 'inbox.second' }, '7'],
        [{ ...live, port: 6001 }, '7'],
    ]) {
        const paused = connect(live, '7', headers, noop, noop).stop();
        const next = connect(config, scope, headers, noop, noop, paused);
        assert.notEqual(Pusher.instances.at(-1), paused.client);
        next.stop();
    }
});

await test('Pending channel authorization prevents transport reuse', (t) => {
    t.mock.method(Pusher.prototype, 'connect', noop);
    const first = connect(live, '7', headers, noop, noop);
    const waiting = Pusher.instances.at(-1).channel('private-inbox.first');
    waiting.subscriptionPending = true;
    assert.equal(first.stop(), undefined);
});
