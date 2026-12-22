import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { drain, item, request, row, save, send } from './message-runtime.mjs';
import { forbiddenChannel, observeEcho } from './message-wire.mjs';

async function openOffer(actor, text) {
    const { page } = actor;
    const echo = observeEcho(page);
    await page.goto('/messages');
    const link = item(page, 'thread-link').filter({
        hasText: 'Grade 10 Mathematics',
    });
    await link.waitFor();
    assert.equal(await link.count(), 1);
    const id = await link.getAttribute('data-id');
    await link.press('Enter');
    await row(page, text).waitFor();
    await echo.subscribed(id);
    return id;
}

async function refused({ page, scope }, id) {
    const url = '/messages/' + id;
    const history = (await request(page, url + '/history', scope, {})).status();
    const send = (
        await request(page, url + '/send', scope, {
            body: 'Have you tried drawing a graph?',
            operationId: randomUUID(),
        })
    ).status();
    assert.equal(history, 404);
    assert.equal(send, 404);
    const status = await request(page, '/notifications/status', scope);
    assert.equal(status.status(), 200);
    // Use the account's own valid inbox token to isolate the thread access check.
    const { live } = await status.json();
    const channel = await forbiddenChannel(
        page,
        'private-thread.' + id + '.' + live.channel.slice('inbox.'.length),
        scope,
    );
    return { history, send, channel };
}

export async function offers({ session }) {
    const invited = await session('math-02');
    const proposal = await session('math-01');
    const rival = await session('hybrid');
    const invitation = await openOffer(invited, 'Which method have you used');
    const first = await openOffer(proposal, 'sketching the graph');
    const second = await openOffer(rival, 'completing the square');
    assert.equal(new Set([invitation, first, second]).size, 3);
    const { page } = await session('hana');
    const echo = observeEcho(page);
    await page.goto('/messages/' + invitation);
    await echo.subscribed(invitation);
    const question =
        'We have tried factoring. Can we also work with the graph?';
    await send(page, question);
    drain();
    await row(invited.page, question).waitFor();
    const answer = 'Yes, we can compare the intercepts with the roots.';
    await send(invited.page, answer);
    drain();
    await row(page, answer).waitFor();
    save('offer-access', {
        exchanged: 2,
        competingTutor: await refused(proposal, invitation),
        unrelated: await refused(await session('abel'), invitation),
        competingProposal: await refused(proposal, second),
        rivalProposal: await refused(rival, first),
    });
    console.log(
        'Invitation exchange and isolated proposals verified in browser sessions.',
    );
}
