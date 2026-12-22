import assert from 'node:assert/strict';
import { copy } from './language.mjs';
import {
    drain,
    enter,
    item,
    observe,
    row,
    save,
    send,
} from './message-runtime.mjs';
import { observeEcho } from './message-wire.mjs';

// Delay a genuine older-page read across a newer committed message. A
// receiver must not replace the older page or jump to the end on refresh.
export async function history({ session, inspect }) {
    const { page } = await session('hana');
    const { page: tutor } = await session('hybrid');
    const setup = observe('free', 'practice');
    drain();
    const path = '/messages/' + setup.id;
    const echo = observeEcho(page);
    await tutor.goto(path);
    await item(tutor, 'thread-body').waitFor();
    await page.goto(path);
    await echo.subscribed(setup.id);
    const list = item(page, 'thread-history');
    const rows = item(page, 'thread-row');
    assert.equal(await rows.count(), 30);
    await list.press('Home');
    await page.waitForFunction(
        () =>
            document.querySelector('[data-test=thread-history]').scrollTop ===
            0,
    );
    const first = await rows.first().getAttribute('data-id');
    const anchor = page.locator(
        '[data-test=thread-row][data-id="' + first + '"] [translate=no]',
    );
    const offset = () =>
        anchor.evaluate(
            (el) =>
                el.getBoundingClientRect().top -
                el.closest('[role=region]').getBoundingClientRect().top,
        );
    const prior = await offset();
    const gate = Promise.withResolvers();
    const ready = Promise.withResolvers();
    const historyUrl = '**' + path + '/history';
    await page.route(historyUrl, async (route) => {
        if (!route.request().postDataJSON().before) return route.continue();
        const response = await route.fetch();
        ready.resolve(response.ok());
        await gate.promise;
        await route.fulfill({ response });
    });
    const newest =
        'Compare the last two intercepts. What pattern do you notice?';
    const timeout = setTimeout(() => ready.resolve(false), 10000);
    try {
        await enter(page, 'thread-older');
        assert.ok(await ready.promise, 'Earlier history was retrieved');
        await send(tutor, newest);
        const listing = page.waitForResponse('**/messages/listing');
        drain();
        assert.ok((await listing).ok());
        assert.ok(echo.counts().thread > 0);
        // A paused request for earlier rows cannot delay a live reply
        // or the permission check on the latest page.
        await row(page, newest).waitFor({ timeout: 10000 });
        const locale = await page.locator('html').getAttribute('lang');
        await page
            .getByRole('button', {
                name: copy[locale].communication.msgNew,
                exact: true,
            })
            .waitFor();
        assert.equal(
            await item(page, 'thread-older').getAttribute('aria-disabled'),
            'true',
        );
        assert.ok(Math.abs(prior - (await offset())) <= 2);
        assert.ok(await list.evaluate((el) => el === document.activeElement));
    } finally {
        clearTimeout(timeout);
        gate.resolve();
    }
    await item(page, 'thread-older').waitFor({ state: 'detached' });
    await row(page, newest).waitFor();
    await item(page, 'thread-latest').waitFor();
    const shift = Math.abs(prior - (await offset()));
    assert.ok(shift <= 2, 'Reading position shifted by ' + shift + ' pixels');
    assert.ok(await list.evaluate((el) => el === document.activeElement));
    const ids = await rows.evaluateAll((items) =>
        items.map((el) => el.dataset.id),
    );
    assert.equal(ids.length, setup.messages + 1);
    assert.ok(ids.every((id, i) => !i || BigInt(id) > BigInt(ids[i - 1])));
    await inspect(page, 'earlier');
    await enter(page, 'thread-latest');
    await item(page, 'thread-latest').waitFor({ state: 'detached' });
    assert.ok(
        await list.evaluate(
            (el) => el.scrollHeight - el.clientHeight - el.scrollTop < 2,
        ),
    );
    await page.unroute(historyUrl);
    save('history', {
        rows: ids.length,
        shiftPixels: shift,
        liveWhileEarlierPending: true,
        retainedFocus: true,
        uniqueOrderedRows: true,
    });
    console.log(
        'Earlier page and live arrival merged without losing reading position.',
    );
}
