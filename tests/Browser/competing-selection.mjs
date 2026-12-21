import assert from 'node:assert/strict';
import { spawn, execFileSync } from 'node:child_process';
import { once } from 'node:events';
import { join } from 'node:path';
import { setTimeout as pause } from 'node:timers/promises';
import { throttleMobile } from './accounts.mjs';
import { copy } from './language.mjs';

const item = (p, name) => p.locator('[data-test="' + name + '"]');
const observer = 'tests/Browser/selection.php';

export async function replay(page, response) {
    const request = response.request();
    const headers = request.headers();
    const copy = await page.request.post(request.url(), {
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': headers['x-xsrf-token'],
            'X-Profile-Scope': headers['x-profile-scope'],
        },
        data: request.postDataJSON(),
        maxRedirects: 0,
    });
    return copy.status();
}
async function verify(id, winner) {
    let actual;
    for (let i = 0; i < 12; i++) {
        actual = JSON.parse(
            execFileSync('php', [observer, 'check', id], { encoding: 'utf8' }),
        );
        if (actual.delivered === 3) break;
        await pause(350);
    }
    assert.deepEqual(actual, {
        hired: true,
        winner,
        selected: true,
        effects: 1,
        delivered: 3,
    });
}

async function prepare(page, id, tutor) {
    page.setDefaultTimeout(14000);
    await page.goto('/requests/' + id + '/proposals');
    const card = item(page, 'proposal').filter({ hasText: tutor });
    await item(card, 'hire').press('Enter');
    const modal = page.getByRole('dialog');
    await modal.getByText(tutor, { exact: true }).waitFor();
    await page.evaluate(() => document.fonts.ready);
    await modal.evaluate((el) => el.scrollTo(0, 0));
    return Number(await card.getAttribute('data-id'));
}

async function select(page) {
    const [response] = await Promise.all([
        page.waitForResponse(
            (r) =>
                r.url().endsWith('/offers') && r.request().method() === 'POST',
        ),
        item(page, 'hire-confirm').press('Enter'),
    ]);
    return response;
}

// Wait at PostgreSQL, beyond the browser and the HTTP middleware. Do not
// accept a sequential stale-page demonstration as proof of overlap.
export async function compete(tabs, id, acceptance) {
    const suffix = acceptance ? '/accept' : '/offers';
    // Queue both genuine browser POSTs before taking the observation lock.
    // Rendering and keyboard scheduling on a slow device must finish first.
    const pending = tabs.map(() => Promise.withResolvers());
    await Promise.all(
        tabs.map((page, i) =>
            page.route(
                '**' + suffix,
                (route) => {
                    pending[i].resolve(route);
                },
                { times: 1 },
            ),
        ),
    );
    const responses = Promise.all(tabs.map(acceptance ?? select));
    const posts = await Promise.race([
        Promise.all(pending.map(({ promise }) => promise)),
        responses.then(() =>
            assert.fail('Both POSTs must wait for the observer'),
        ),
    ]);
    for (const post of posts) {
        assert.equal(post.request().method(), 'POST');
        assert.equal(
            new URL(post.request().url()).pathname,
            (acceptance ? '/agreements/' : '/requests/') + id + suffix,
        );
    }

    const hold = spawn(
        'php',
        [observer, acceptance ? 'hold-agreement' : 'hold', id],
        {
            stdio: ['ignore', 'pipe', 'inherit'],
        },
    );
    const finished = once(hold, 'exit');
    try {
        let output = '';
        hold.stdout.setEncoding('utf8');
        hold.stdout.on('data', (chunk) => {
            output += chunk;
        });
        await Promise.race([once(hold.stdout, 'data'), finished]);
        assert.match(output, /ready/);
        // PHP's CLI listener can accept two sockets on one worker. Once
        // the first worker is blocked, dispatch the competing POST while
        // the first is still in flight. Only the observer can release them.
        const waiting = Promise.race([once(hold.stdout, 'data'), finished]);
        await posts[0].continue();
        await waiting;
        assert.match(output, /waiting/);
        await posts[1].continue();
        const results = await responses;
        assert.equal((await finished)[0], 0);
        assert.match(
            output,
            /overlap/,
            output.trim() + ' HTTP ' + results.map((r) => r.status()).join('/'),
        );
        assert.deepEqual(
            results.map((r) => r.status()).sort((a, b) => a - b),
            acceptance ? [200, 200] : [200, 409],
        );
        return results;
    } finally {
        if (hold.exitCode === null) hold.kill();
    }
}

export async function race({ customer, id, check, capture, narrow, errors }) {
    const baseURL = process.env.APP_URL;
    const videoDir = !narrow && process.env.EVIDENCE_DIR;
    const viewport = narrow
        ? customer.viewportSize()
        : { width: 880, height: 980 };
    const context = await customer
        .context()
        .browser()
        .newContext({
            baseURL,
            viewport,
            storageState: await customer.context().storageState(),
            ...(videoDir
                ? { recordVideo: { dir: videoDir, size: viewport } }
                : {}),
        });
    await context.route('**/*', (r) =>
        new URL(r.request().url()).origin === baseURL
            ? r.continue()
            : r.abort(),
    );
    const tabs = await Promise.all([context.newPage(), context.newPage()]);
    const names = ['Selam Example', 'Tigist Assefa'];
    for (const page of tabs) {
        if (narrow) await throttleMobile(page);
        page.on('pageerror', (e) => errors.push(e.name));
        page.on('response', (r) => {
            if (r.status() >= 500) errors.push(r.status());
        });
    }
    try {
        const ids = await Promise.all(
            tabs.map((p, i) => prepare(p, id, names[i])),
        );
        assert.notEqual(ids[0], ids[1]);
        if (videoDir) await pause(3400);
        await Promise.all(tabs.map((p) => item(p, 'hire-confirm').focus()));
        if (videoDir) await pause(2500);
        const responses = await compete(tabs, id);
        const win = responses.findIndex((r) => r.ok());
        await item(tabs[1 - win], 'offer-conflict')
            .filter({ hasText: copy.en.offers.ofConflict })
            .waitFor();
        assert.equal(await item(tabs[win], 'offer-conflict').count(), 0);
        for (const page of tabs) {
            const result = item(page, 'hire-outcome');
            await result.getByText(names[win], { exact: true }).waitFor();
            await result
                .getByText(copy.en.offers.ofPending, { exact: true })
                .waitFor();
            await page.evaluate(() => window.scrollTo(0, 0));
            assert.equal(await item(page, 'hire').count(), 0);
            await check(page);
        }
        assert.equal(await replay(tabs[win], responses[win]), 200);
        await verify(id, ids[win]);
        await capture(tabs[win], 'selected');
        await capture(tabs[1 - win], 'conflict');
        if (videoDir) await pause(4400);
        console.log(
            'PostgreSQL observed two blocked HTTP selections. Winning tab',
            win + 1,
            'one hire, one conflict, replay, one audit event, two selection notices, one closure notice.',
        );
    } finally {
        await context.close();
        if (videoDir)
            for (const [i, page] of tabs.entries()) {
                const video = page.video();
                await video.saveAs(
                    join(videoDir, 'selection-' + (i + 1) + '.webm'),
                );
                await video.delete();
            }
    }
}
