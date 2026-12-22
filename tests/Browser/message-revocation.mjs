import assert from 'node:assert/strict';
import { copy } from './language.mjs';
import { randomUUID } from 'node:crypto';
import { setTimeout as pause } from 'node:timers/promises';
import {
    active,
    connection,
    drain,
    enter,
    item,
    observe,
    request,
    row,
    save,
    send,
} from './message-runtime.mjs';
import {
    forbiddenChannel,
    forbiddenOrigin,
    holdSubscription,
    observeEcho,
} from './message-wire.mjs';

async function attach(page, buffer) {
    const upload = page.waitForResponse('**/upload');
    await item(page, 'thread-file').setInputFiles({
        name: 'Graph exercise.jpg',
        mimeType: 'image/jpeg',
        buffer,
    });
    assert.equal((await upload).status(), 200);
    await item(page, 'thread-attachment').waitFor();
    return (await upload).json();
}

async function proveDenied(page, scope, url, attachment, draft, message) {
    const statuses = {};
    for (const [name, [path, body]] of Object.entries({
        history: ['/history', {}],
        older: ['/history', { before: message }],
        read: ['/read', { message }],
        send: [
            '/send',
            {
                operationId: randomUUID(),
                body: 'Could you check this exercise?',
                attachments: [draft],
            },
        ],
        attachment: ['/attachments/' + attachment],
    })) {
        const response = await request(page, url + path, scope, body);
        statuses[name] = response.status();
        assert.equal(response.status(), 404, 'Denied ' + name);
    }
    return statuses;
}

export async function revocation({ browser, session, inspect, watch, record }) {
    const before = observe('circle');
    const path = '/messages/' + before.id;
    const tutor = (await session('hybrid')).page;
    const remaining = (await session('hana')).page;
    await tutor.goto(path);
    await remaining.goto(path);
    await Promise.all(
        [tutor, remaining].map((p) => item(p, 'thread-body').waitFor()),
    );
    const liya = await session('liya');
    const sami = await session('sami');
    const student = await record(liya.page, 'learner');
    const leader = await record(sami.page, 'leader');
    const echo = observeEcho(student);
    const start = performance.now();
    const markers = {};
    const mark = (stage) => {
        markers[stage] = Math.round(performance.now() - start);
    };

    await leader.goto('/groups/' + before.group);
    const member = item(leader, 'group-roster')
        .locator('li')
        .filter({ hasText: 'Liya Example' });
    await item(member, 'group-remove').waitFor();
    await student.goto('/messages');
    const link = student.locator(
        '[data-test=thread-link][data-id="' + before.id + '"]',
    );
    await link.press('Enter');
    await active(student, before.id).waitFor();
    const wire = await echo.subscribed(before.id);
    const held = await holdSubscription(liya.page, wire, liya.scope);
    const origin = await forbiddenOrigin(browser, wire.url);
    const forged = await forbiddenChannel(
        remaining,
        wire.channel,
        (await session('hana')).scope,
    );
    mark('authorized');
    await inspect(student, 'group');
    const download = item(student, 'thread-download').first();
    const attachment = await download.getAttribute('data-attachment');
    const [file, response] = await Promise.all([
        student.waitForEvent('download'),
        student.waitForResponse('**/attachments/' + attachment),
        download.press('Enter'),
    ]);
    assert.equal(response.status(), 200);
    assert.match(response.headers()['cache-control'], /no-store/);
    assert.match(response.headers()['content-disposition'], /^attachment;/);
    assert.equal(response.headers()['content-type'], 'image/jpeg');
    assert.equal(response.headers()['x-content-type-options'], 'nosniff');
    const chunks = [];
    for await (const chunk of await file.createReadStream()) chunks.push(chunk);
    const graph = Buffer.concat(chunks);
    assert.equal(graph.readUInt16BE(), 0xffd8);
    await file.delete();
    mark('downloaded');
    const staged = await attach(student, graph);
    await item(student, 'thread-body').fill('Could you check this exercise?');
    await inspect(student, 'attachment');
    const message = await item(student, 'thread-row')
        .last()
        .getAttribute('data-id');
    // Keep the first exercise in view while a real live reply arrives.
    const history = item(student, 'thread-history');
    await history.focus();
    await history.press('Home');
    await item(student, 'thread-latest').waitFor();
    await student.waitForFunction(
        () =>
            document.querySelector('[data-test=thread-history]').scrollTop ===
            0,
    );
    const first = 'Try using the slope between four and six seconds.';
    await send(tutor, first);
    const previous = echo.counts();
    echo.reset();
    drain();
    await row(student, first).waitFor();
    const latency = echo.latency();
    const signals = echo.counts();
    assert.ok(signals.thread > previous.thread, 'Real thread signal');
    assert.ok(signals.inbox > previous.inbox, 'Real notice signal');
    assert.ok(latency < 10000, 'Earlier than the periodic refresh');
    assert.ok(
        await history.evaluate(
            (el) => el === document.activeElement && el.scrollTop === 0,
        ),
    );
    const locale = await student.locator('html').getAttribute('lang');
    await student
        .getByRole('button', {
            name: copy[locale].communication.msgNew,
            exact: true,
        })
        .waitFor();
    await enter(student, 'thread-latest');
    await item(student, 'thread-latest').waitFor({ state: 'detached' });
    assert.ok(
        await history.evaluate(
            (el) =>
                el === document.activeElement &&
                el.scrollHeight - el.clientHeight - el.scrollTop < 2,
        ),
    );
    assert.equal(
        await item(student, 'thread-body').inputValue(),
        'Could you check this exercise?',
    );
    const delivered = await held();
    assert.ok(delivered > 0, 'The separate subscription was receiving signals');
    const stored = observe('circle');
    assert.equal(stored.latestNotice, 1);
    mark('delivered');
    const pending = 'We will discuss acceleration in the next exercise.';
    await send(tutor, pending);
    const queued = observe('circle');
    assert.ok(queued.queued > 0);
    assert.equal(queued.latestNotice, 0);
    mark('queued');
    await enter(member, 'group-remove');
    await item(leader, 'group-confirm').waitFor();
    await inspect(leader, 'removal');
    const removal = leader.waitForResponse(
        '**/groups/' + before.group + '/members',
    );
    await enter(leader, 'group-confirm');
    assert.ok([302, 303].includes((await removal).status()));
    await member.waitFor({ state: 'detached' });
    await item(leader, 'group-roster').waitFor();
    mark('removed');
    await inspect(leader, 'roster');
    await student.bringToFront();
    drain();
    await item(student, 'thread-revoked').waitFor();
    await link.waitFor({ state: 'detached' });
    assert.equal(await item(student, 'thread-body').count(), 0);
    assert.equal(await item(student, 'thread-download').count(), 0);
    assert.equal(await item(student, 'thread-row').count(), 0);
    assert.equal(await item(student, 'thread-attachment').count(), 0);
    assert.equal(await item(student, 'thread-active').count(), 0);
    assert.equal(await item(student, 'thread-send').count(), 0);
    assert.ok(
        await item(student, 'thread-revoked').evaluate(
            (el) => el === document.activeElement,
        ),
    );
    assert.equal(observe('circle').latestNotice, 0);
    mark('cleared');
    await inspect(student, 'revoked');
    await row(remaining, pending).waitFor();
    const after = 'Find the speed on the first section of the graph.';
    const other = await attach(tutor, graph);
    await send(tutor, after);
    drain();
    await row(remaining, after).waitFor();
    await inspect(remaining, 'remaining');
    const visible = await student.locator('main').innerText();
    for (const text of [first, pending, after, 'Physics study circle'])
        assert.ok(!visible.includes(text), 'Removed content cleared');
    const frameDelta = (await held()) - delivered;
    assert.equal(
        frameDelta,
        0,
        'No restricted thread signals on the deliberately retained subscription',
    );
    assert.equal(echo.counts().unsafe, 0);
    const current = observe('circle');
    assert.equal(current.latestNotice, 0);
    assert.equal(current.notices, stored.notices);
    const denied = await proveDenied(
        student,
        liya.scope,
        path,
        attachment,
        staged.id,
        message,
    );
    denied.newAttachment = (
        await request(student, path + '/attachments/' + other.id, liya.scope)
    ).status();
    assert.equal(denied.newAttachment, 404);
    denied.resubscribe = await forbiddenChannel(
        student,
        wire.channel,
        liya.scope,
    );
    const checked = observe('circle');
    for (const key of ['messages', 'bound', 'notices', 'queued'])
        assert.equal(
            checked[key],
            current[key],
            'Refused submission must preserve ' + key,
        );
    for (const key of ['terms', 'claims'])
        assert.ok(before[key] === checked[key], 'Unchanged ' + key);
    mark('denied');
    await student.context().setOffline(true);
    await connection(student, 'offline').waitFor();
    await student.context().setOffline(false);
    await connection(student, 'live').waitFor();
    assert.equal(
        (await request(student, path + '/history', liya.scope, {})).status(),
        404,
    );
    assert.equal(await link.count(), 0);
    await item(student, 'thread-link').first().waitFor();
    mark('reconnected');
    await inspect(student, 'reconnected');
    await pause(1200);
    save('revocation', {
        markers,
        origin,
        forged,
        authorizedDownload: response.status(),
        denied,
        retainedSocketFramesBeforeRemoval: delivered,
        restrictedFramesAfterRemoval: frameDelta,
        readingPositionPreserved: true,
        echo: echo.counts(),
        protectedHistoryAfterChangeMs: latency,
        queuedBeforeRemoval: queued.queued,
        restrictedNotices: checked.notices - stored.notices,
        rejectedSend: {
            messages: checked.messages - current.messages,
            bound: checked.bound - current.bound,
            jobs: checked.queued - current.queued,
        },
        termsAndClaimsUnchanged: true,
    });
    await watch('learner', student);
    await watch('leader', leader);
    console.log(
        'Live group removal, held socket, attachment, queued job and stale send passed.',
    );
}
