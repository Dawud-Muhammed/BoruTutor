import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { work } from './accounts.mjs';
import { copy, languages, selectLanguage } from './language.mjs';
import { checkReflow, inspectLocalized } from './layout.mjs';
import { checkTree, tabTo } from './semantics.mjs';

const test = (page, id) => page.locator('[data-test="' + id + '"]');
const bell = (page) => test(page, 'notifications-button');
const dialog = (page) => test(page, 'notifications-preview');

async function preview(page) {
    const [response] = await Promise.all([
        page.waitForResponse('**/notifications/preview'),
        bell(page).press('Enter'),
    ]);
    assert.ok(response.ok());
    assert.ok(response.headers()['cache-control'].includes('no-store'));
    return response;
}

async function dismiss(page) {
    await page.keyboard.press('Escape');
    await dialog(page).waitFor({ state: 'detached' });
    await page.locator('[data-test=notifications-button]:focus').waitFor();
}

function replay(memberId) {
    assert.equal(process.env.DB_DATABASE, 'borututor_test');
    assert.equal(process.env.DB_USERNAME, 'borututor_test');
    assert.ok(Number.isSafeInteger(memberId));
    execFileSync(
        'php',
        ['artisan', 'test', 'tests/Browser/ReplayNotificationTest.php'],
        {
            env: {
                ...process.env,
                APP_ENV: 'testing',
                SMS_CATCHER_ENABLED: 'false',
                BROWSER_REPLAY_MEMBER: String(memberId),
            },
            stdio: 'pipe',
            timeout: 45000,
        },
    );
    work();
}

export async function firstNotice(page, other, memberId) {
    replay(memberId);
    await page.reload();
    await bell(page).getByText('1', { exact: true }).waitFor();
    await page.route(
        '**/notifications/preview',
        (route) => route.abort('failed'),
        { times: 1 },
    );
    await bell(page).press('Enter');
    const sheet = dialog(page);
    await sheet.getByRole('alert').waitFor();
    await sheet.evaluate((el) =>
        Promise.all(el.getAnimations().map((a) => a.finished)).then(() => true),
    );
    await checkTree(page, 'en', 'inbox-error');
    const retry = sheet.getByRole('button', { name: copy.en.common.retry });
    await tabTo(page, retry);
    const [response] = await Promise.all([
        page.waitForResponse('**/notifications/preview'),
        retry.press('Enter'),
    ]);
    const { items, unreadCount } = await response.json();
    assert.equal(unreadCount, 1);
    assert.equal(items.length, 1);
    assert.deepEqual(Object.keys(items[0]).sort(), [
        'id',
        'read',
        'time',
        'title',
    ]);
    assert.equal(items[0].title, 'inboxPhotoUpdated');
    const open = test(sheet, 'notification-open');
    await open.waitFor();
    await checkTree(page, 'en', 'inbox-preview');
    await checkReflow(page, 'en', 'inbox preview');
    const size = page.viewportSize();
    await page.setViewportSize({ width: 320, height: 812 });
    await checkReflow(page, 'en', 'inbox preview narrow');
    await page.setViewportSize(size);

    const empty = await preview(other);
    assert.deepEqual(await empty.json(), { items: [], unreadCount: 0 });
    await dialog(other).getByText(copy.en.notifications.inboxEmpty).waitFor();
    await dismiss(other);
    const status = await other.evaluate(
        async ({ id, scope }) => {
            const token = document.cookie
                .split('; ')
                .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
                .slice('XSRF-TOKEN='.length);
            const result = await fetch('/notifications/' + id + '/read', {
                method: 'PATCH',
                headers: {
                    Accept: 'application/json',
                    'X-Inbox-Scope': scope,
                    'X-XSRF-TOKEN': decodeURIComponent(token),
                },
            });
            return result.status;
        },
        { id: items[0].id, scope: empty.request().headers()['x-inbox-scope'] },
    );
    assert.equal(status, 404);

    await page.bringToFront();
    await tabTo(page, open);
    const [read] = await Promise.all([
        page.waitForResponse(
            (r) =>
                r.request().method() === 'PATCH' && r.url().endsWith('/read'),
        ),
        open.press('Enter'),
    ]);
    assert.deepEqual(await read.json(), { unreadCount: 0 });
    await sheet.waitFor({ state: 'detached' });
    await page.waitForURL('**/settings/profile');
    await bell(page).locator('span').waitFor({ state: 'detached' });
    const state = await (await preview(page)).json();
    assert.equal(state.items[0].read, true);
    await dismiss(page);
    console.log(
        'Inbox replay, failed preview, retry, keyboard, recipient isolation and read on open passed',
    );
}

async function languagesOn(page, screen, key, group) {
    for (const locale of Object.keys(languages)) {
        if (locale !== 'en')
            await selectLanguage(page, locale, { keyboard: true });
        await page
            .locator('main')
            .getByText(copy[locale][group][key], { exact: true })
            .first()
            .waitFor();
        await inspectLocalized(page, locale, screen);
    }
    await selectLanguage(page, 'en', { keyboard: true });
}

async function saveSupport(page) {
    const submit = page.locator('main button[type=submit]');
    await tabTo(page, submit);
    const [response] = await Promise.all([
        page.waitForResponse(
            (r) =>
                r.url().endsWith('/settings/support') &&
                r.request().method() === 'PATCH',
        ),
        submit.press('Enter'),
    ]);
    assert.equal(response.status(), 303);
    await page
        .getByText(copy.en.support.supportSaved, { exact: true })
        .first()
        .waitFor();
    await page.reload();
}

export async function inboxAndSupport(page) {
    const viewport = page.viewportSize();
    await page.reload();
    const state = await (await preview(page)).json();
    assert.equal(state.items.length, 3);
    assert.equal(state.unreadCount, 2);
    const sheet = dialog(page);
    await test(sheet, 'notification-read').first().waitFor();
    await test(sheet, 'notification-read').first().press('Enter');
    await test(sheet, 'notification-read')
        .nth(1)
        .waitFor({ state: 'detached' });
    await test(sheet, 'notifications-history').press('Enter');
    await page.waitForURL('**/notifications');
    await sheet.waitFor({ state: 'detached' });
    const main = page.locator('main');
    await test(main, 'notification-read').waitFor();
    await languagesOn(
        page,
        'notifications',
        'inboxPhotoRemoved',
        'notifications',
    );
    await test(main, 'notifications-read-all').press('Enter');
    await test(main, 'notification-read').waitFor({ state: 'detached' });
    await page.reload();
    await test(main, 'notification-item').first().waitFor();
    assert.equal(await test(main, 'notification-item').count(), 3);
    assert.equal(await test(main, 'notification-read').count(), 0);
    await page
        .locator('a[href="/settings/support"]:visible')
        .first()
        .press('Enter');
    await page.waitForURL('**/settings/support');
    const captions = main.locator('input[value=supportCaptions]');
    await captions.press('Space');
    await languagesOn(page, 'learning-support', 'supportCaptions', 'support');
    assert.ok(await captions.isChecked());
    await captions.focus();
    await saveSupport(page);
    assert.ok(await captions.isChecked());
    const response = await page.goto('/dashboard');
    assert.equal((await response.text()).includes('supportCaptions'), false);
    await page.goto('/settings/support');
    await captions.press('Space');
    await saveSupport(page);
    assert.equal(await captions.isChecked(), false);
    await page.emulateMedia({ colorScheme: 'light' });
    await page.setViewportSize(viewport);
    console.log(
        'Notification history, single and bulk read, private support and six-language layouts passed',
    );
}
