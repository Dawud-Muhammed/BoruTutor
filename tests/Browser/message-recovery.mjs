import assert from 'node:assert/strict';
import { setTimeout as pause } from 'node:timers/promises';
import { copy } from './language.mjs';
import {
    active,
    connection,
    directory,
    drain,
    enter,
    item,
    observe,
    request,
    row,
    save,
    send,
    startSocket,
    stopSocket,
} from './message-runtime.mjs';
import { holdSubscription, observeEcho } from './message-wire.mjs';

async function interrupted(page, path, text) {
    const committed = Promise.withResolvers();
    const release = Promise.withResolvers();
    const button = item(page, 'thread-send');
    const attempts = [];
    const capture = (request) => {
        if (
            request.method() === 'POST' &&
            new URL(request.url()).pathname === path + '/send'
        )
            attempts.push(request.postDataJSON().operationId);
    };
    page.on('request', capture);
    await page.route(
        '**' + path + '/send',
        async (route) => {
            try {
                const result = await route.fetch();
                committed.resolve(result.ok());
                await release.promise;
            } finally {
                await route.abort('failed');
            }
        },
        { times: 1 },
    );
    const timeout = setTimeout(() => committed.resolve(false), 15000);
    try {
        await item(page, 'thread-body').fill(text);
        await button.press('Enter');
        assert.ok(
            await committed.promise,
            'The server committed before the reply was dropped',
        );
        // A busy send stays focusable. Activate it again before the browser
        // learns the result, then verify the retry uses the same operation.
        assert.equal(await button.getAttribute('aria-busy'), 'true');
        assert.equal(await button.getAttribute('aria-disabled'), 'true');
        await button.press('Enter');
        await button.press('Space');
        assert.equal(await item(page, 'thread-sent').count(), 0);
        assert.equal(await item(page, 'thread-body').inputValue(), text);
        release.resolve();
        await item(page, 'thread-error').waitFor();
        assert.equal(attempts.length, 1);
        assert.equal(await item(page, 'thread-body').inputValue(), text);
        await button.press('Enter');
        await item(page, 'thread-sent').waitFor();
        await row(page, text).waitFor();
        assert.equal(await row(page, text).count(), 1);
        assert.equal(attempts.length, 2);
        assert.ok(attempts[0] && attempts[0] === attempts[1]);
    } finally {
        clearTimeout(timeout);
        release.resolve();
        page.off('request', capture);
    }
}

async function toggle(page, enabled) {
    const checkbox = item(page, 'notification-messages');
    if (!(await checkbox.isVisible()))
        await enter(page, 'notifications-preferences');
    assert.equal(await checkbox.isChecked(), !enabled);
    const response = page.waitForResponse('**/notifications/preferences');
    await checkbox.press('Space');
    assert.equal((await response).status(), 200);
    await page
        .locator(
            '[data-test=notification-messages]' +
                (enabled ? ':checked' : ':not(:checked)'),
        )
        .waitFor();
}

async function viewInbox(page) {
    await page.goto('/notifications');
    await item(page, 'notification-item').first().waitFor();
    await item(page, 'notifications-category').selectOption('messages');
    return page
        .locator('main [data-test=notification-item][data-read=false]')
        .filter({ hasText: copy.en.notifications.inboxMessageNew });
}

async function count(page, value) {
    await page
        .locator(
            '[data-test=notifications-button][data-unread="' + value + '"]',
        )
        .first()
        .waitFor();
}

async function stallStatus(page) {
    // Let the protected read reach the server, then stall delivery to the
    // app. Only observe cancellation, never record the response or headers.
    await page.evaluate(() => {
        const original = window.fetch;
        window.fetch = async (...args) => {
            const path = new URL(args[0]?.url ?? args[0], location.href)
                .pathname;
            if (path !== '/notifications/status') return original(...args);
            window.fetch = original;
            const result = await original(...args);
            if (!result.ok) return result;
            const signal = args[1].signal;
            return new Promise((_, reject) => {
                window.statusProbe = 'pending';
                signal.addEventListener(
                    'abort',
                    () => {
                        window.statusProbe = 'cancelled';
                        reject(signal.reason);
                    },
                    { once: true },
                );
            });
        };
    });
    await enter(page, 'thread-refresh');
    await page.waitForFunction(() => window.statusProbe === 'pending');
}

export async function recovery({ session, inspect, record, watch }) {
    const tutor = (await session('hybrid')).page;
    const { page: original, scope } = await session('ruth');
    const before = observe('ruth');
    const path = '/messages/' + before.id;
    await tutor.goto(path);
    await item(tutor, 'thread-body').waitFor();
    const page = await record(original, 'recipient');
    const zero = performance.now();
    const markers = {};
    const mark = (name) => {
        markers[name] = Math.round(performance.now() - zero);
    };
    const echo = observeEcho(page);
    await page.goto(path);
    await item(page, 'thread-body').waitFor();
    await echo.subscribed(before.id);
    mark('authorized');
    const baseline = Number(
        await item(page, 'notifications-button')
            .first()
            .getAttribute('data-unread'),
    );
    const draft = 'እናመሰግናለን! I will try both exercises.';
    await item(page, 'thread-body').fill(draft);
    await page.context().setOffline(true);
    await connection(page, 'offline').waitFor();
    mark('offline');
    await inspect(page, 'offline');
    const one = 'First, draw the axes and label each interval.';
    const two = 'Then compare the two gradients.';
    await interrupted(tutor, path, one);
    await send(tutor, two);
    mark('committed');
    const stored = observe('ruth');
    assert.equal(
        stored.messages - before.messages,
        2,
        'Two messages including the retried send',
    );
    const rollback = observe('ruth', 'rollback');
    assert.equal(rollback.pending.messages, 1);
    assert.ok(rollback.pending.jobs > 0);
    assert.equal(rollback.messages, stored.messages);
    assert.equal(rollback.queued, stored.queued);
    drain();
    const committed = observe('ruth');
    assert.equal(committed.latestNotice, 1);
    assert.equal(committed.unread - before.unread, 2);
    assert.equal(committed.notices - before.notices, 2);
    assert.equal(committed.unopened - before.unopened, 2);
    observe('ruth', 'replay');
    drain();
    assert.deepEqual(observe('ruth'), committed);
    mark('replayed');
    assert.equal(
        await row(page, one).count(),
        0,
        'Disconnected recipient has no new row',
    );
    for (let pass = 1; pass <= 2; pass++) {
        if (pass === 2) {
            await stallStatus(page);
            await page.context().setOffline(true);
            await connection(page, 'offline').waitFor();
            assert.equal(
                await page.evaluate(() => window.statusProbe),
                'cancelled',
            );
            mark('offlineAgain');
        }
        await page.context().setOffline(false);
        await connection(page, 'live').waitFor();
        await echo.subscribed(before.id);
        await row(page, two).waitFor();
        await count(page, baseline + 2);
        for (const text of [one, two])
            assert.equal(await row(page, text).count(), 1);
        assert.equal(await row(page, 'The discarded exercise').count(), 0);
        assert.equal(await item(page, 'thread-body').inputValue(), draft);
        assert.equal(
            await item(page, 'thread-active').getAttribute('data-unread'),
            String(committed.unread),
        );
        assert.deepEqual(observe('ruth'), committed);
        mark('reconnected' + pass);
        if (directory) await pause(1200);
    }
    assert.ok(echo.counts().connections >= 3);
    await inspect(page, 'recovered');
    mark('secondTab');
    const second = await page.context().newPage();
    const unread = await viewInbox(second);
    await unread.nth(1).waitFor();
    assert.equal(await unread.count(), 2);
    await inspect(second, 'notices');
    mark('notices');
    if (directory) await pause(1500);
    const opened = second.waitForResponse(
        (r) => r.request().method() === 'PATCH' && r.url().endsWith('/read'),
    );
    await item(unread.first(), 'notification-open').press('Enter');
    assert.equal((await opened).status(), 200);
    await active(second, before.id).waitFor();
    drain();
    await count(page, baseline + 1);
    await count(second, baseline + 1);
    assert.equal(observe('ruth').unopened, committed.unopened - 1);
    mark('opened');
    await inspect(page, 'synchronized');
    if (directory) await pause(1200);
    await enter(page, 'thread-read');
    await item(page, 'thread-read').waitFor({ state: 'detached' });
    drain();
    await count(second, baseline);
    assert.equal(observe('ruth').unread, 0);
    mark('read');
    if (directory) await pause(1200);

    const pending =
        'The gradient is the change in distance divided by elapsed time.';
    await send(tutor, pending);
    assert.ok(observe('ruth').queued > 0);
    await second.goto('/notifications');
    await toggle(second, false);
    drain();
    await row(page, pending).waitFor();
    assert.equal(observe('ruth').notices, committed.notices);
    await inspect(second, 'preferences');
    await toggle(second, true);
    drain();
    await watch('notification', second, false);

    await page.bringToFront();
    await stopSocket();
    await connection(page, 'refresh').waitFor();
    mark('stopped');
    const http =
        'We can still discuss the graph while the live service is unavailable.';
    const start = performance.now();
    await send(tutor, http);
    // The foreground fallback interval is twenty seconds. There is no
    // active socket, browser click, reload or queue delivery in this window.
    await row(page, http).waitFor({ timeout: 26000 });
    const elapsed = Math.round(performance.now() - start);
    mark('fallback');
    await inspect(page, 'fallback');
    await startSocket();
    await connection(page, 'live').waitFor({ timeout: 20000 });
    const wire = await echo.subscribed(before.id);
    const held = await holdSubscription(original, wire, scope);
    drain();
    await row(page, http).waitFor();
    const prior = await held(1);
    assert.ok(prior > 0);
    assert.equal(await row(page, http).count(), 1);
    assert.equal(observe('ruth').latestNotice, 1);
    mark('restarted');
    // The original context has the same authenticated session. It is never
    // recorded, including browser controls and the logout destination.
    const logout = await original.context().newPage();
    await logout.goto('/dashboard');
    await logout
        .getByRole('button', { name: copy.en.common.menu, exact: true })
        .first()
        .press('Enter');
    await logout
        .locator('[data-test=logout-button]:visible')
        .first()
        .press('Enter');
    await logout.waitForURL(
        (url) => url.pathname === '/' || url.pathname === '/login',
    );
    await page.bringToFront();
    if (await item(page, 'thread-refresh').isVisible())
        await item(page, 'thread-refresh').press('Enter');
    await item(page, 'thread-revoked').waitFor();
    assert.equal(await item(page, 'thread-row').count(), 0);
    mark('signedOut');
    await send(
        tutor,
        'We will work through another example at the next lesson.',
    );
    drain();
    const denied = await request(page, path + '/history', scope, {});
    assert.ok([401, 403, 419].includes(denied.status()));
    const staleFrames = (await held()) - prior;
    assert.equal(staleFrames, 0);
    assert.equal(echo.counts().unsafe, 0);
    save('recovery', {
        markers,
        missed: committed.messages - before.messages,
        notices: committed.notices - before.notices,
        rollback: {
            tentative: rollback.pending,
            committed: rollback.messages - stored.messages,
            queued: rollback.queued - stored.queued,
        },
        replayedEventStoredNotices: committed.latestNotice,
        reconciliations: 2,
        headerDeltaOnOpen: -1,
        recoveredDraft: true,
        echo: echo.counts(),
        httpFallbackMs: elapsed,
        staleSession: denied.status(),
        staleFrames,
    });
    await watch('recipient', page);
    console.log(
        'Missed messages, replay, rollback, two reconnects, inbox sync, preferences, HTTP fallback and logout passed.',
    );
}
