import assert from 'node:assert/strict';
import { tabTo } from './semantics.mjs';

export const item = (page, name) => page.locator('[data-test="' + name + '"]');
export const field = (page, name) => page.locator('[name="' + name + '"]');
export const enter = (page, name) => item(page, name).press('Enter');
export const ready = (page) => item(page, 'agreement').waitFor();
export const accepted = (page, role) =>
    item(page, 'status-' + role).getAttribute('data-accepted');

export async function find(page, title) {
    await page.goto('/agreements');
    for (let index = 1; index <= 10; index++) {
        const links = item(page, 'agreement-link');
        await links.first().waitFor();
        const match = links.filter({
            has: page.getByRole('heading', { name: title, exact: true }),
        });
        if (await match.count()) {
            const url = await match.getAttribute('href');
            assert.match(url, /^\/agreements\/[\da-f-]{36}$/);
            return url;
        }
        const next = item(page, 'find-page-' + (index + 1));
        if (!(await next.count())) break;
        await next.press('Enter');
        await page
            .locator(
                '[data-test="find-page-' +
                    (index + 1) +
                    '"][aria-current=page]',
            )
            .waitFor();
    }
    assert.fail('Expected fictional agreement ' + title);
}
export async function open(page, url) {
    assert.equal((await page.goto(url)).status(), 200);
    await ready(page);
}

export async function authorize(page, url, password) {
    await page.goto(url + '/review');
    if (new URL(page.url()).pathname.endsWith('/confirm-password')) {
        await field(page, 'password').fill(password);
        await enter(page, 'confirm-password-button');
    }
    await ready(page);
}

export async function price(page, ...amounts) {
    const labels = ['total', 'commission', 'net'];
    for (let i = 0; i < amounts.length; i++) {
        const result = item(page.locator('main'), 'fee-' + labels[i]);
        await result.waitFor();
        assert.equal(
            await result.getAttribute('data-santim'),
            String(amounts[i]),
        );
        assert.match(await result.innerText(), /ETB/);
    }
}

export async function confirm(page, status = 200) {
    const dialog = page.getByRole('dialog');
    await dialog.waitFor();
    await tabTo(page, item(dialog, 'agreement-confirm'));
    const [response] = await Promise.all([
        page.waitForResponse(
            (r) =>
                r.url().endsWith('/accept') && r.request().method() === 'POST',
        ),
        page.keyboard.press('Enter'),
    ]);
    assert.equal(response.status(), status);
    await dialog.waitFor({ state: 'detached' });
    if (status === 409) await item(page, 'agreement-conflict').waitFor();
    if (status === 200) {
        await item(page, 'agreement-saved').waitFor();
        await ready(page);
    }
    return response;
}
export async function accept(page) {
    await enter(page, 'agreement-accept');
    return confirm(page);
}

export async function publish(page) {
    await page.locator('[data-test=agreement-preview]:enabled').press('Enter');
    await enter(page, 'agreement-submit');
    await item(page, 'agreement-editor').waitFor({ state: 'detached' });
    await ready(page);
}

export async function stale(customer, tutor, { pause = async () => {} } = {}) {
    const url = await find(customer, 'Revision practice');
    const old = await customer.context().newPage();
    old.setDefaultTimeout(14000);
    try {
        await old.setViewportSize(customer.viewportSize());
        await open(customer, url);
        await open(old, url);
        await price(customer, 80000, 4000, 76000);
        await enter(old, 'agreement-accept');
        await old.getByRole('dialog').waitFor();
        await pause('first', customer);
        await accept(customer);
        assert.equal(await accepted(customer, 'customer'), 'true');
        assert.equal(await accepted(customer, 'tutor'), 'false');
        await pause('one', customer);
        await open(tutor, url);
        await enter(tutor, 'agreement-edit');
        await field(tutor, 'amount').fill('900.00');
        await field(tutor, 'lessons.1.allocation').fill('600.00');
        await price(tutor, 90000, 4500, 85500);
        await pause('editor', tutor);
        await publish(tutor);
        assert.equal(
            await item(tutor, 'agreement').getAttribute('data-revision'),
            '2',
        );
        assert.equal(await accepted(tutor, 'customer'), 'false');
        await pause('counter', tutor);
        await pause('old', old);
        await confirm(old, 409);
        await price(old, 90000, 4500, 85500);
        assert.equal(await accepted(old, 'customer'), 'false');
        assert.equal(await accepted(old, 'tutor'), 'false');
        const changes = old.locator('section[data-test=agreement-changes]');
        assert.match(await changes.innerText(), /800\.00/);
        assert.match(await changes.innerText(), /900\.00/);
        assert.equal(
            await changes.locator('[data-santim]').getAttribute('data-santim'),
            '10000',
        );
        await pause('conflict', old);
        await accept(tutor);
        assert.equal(await accepted(tutor, 'tutor'), 'true');
        assert.equal(await accepted(tutor, 'customer'), 'false');
        assert.equal(
            await item(tutor, 'agreement').getAttribute('data-status'),
            'awaiting',
        );
        await pause('tutor', tutor);
        await open(customer, url);
        await enter(customer, 'history-1');
        await customer.locator('[data-status=superseded]').waitFor();
        assert.equal(await accepted(customer, 'customer'), 'true');
        assert.equal(await item(customer, 'agreement-accept').count(), 0);
        await enter(customer, 'history-2');
        await item(customer, 'agreement-accept').waitFor();
        await pause('again', customer);
        await accept(customer);
        assert.equal(
            await item(customer, 'agreement').getAttribute('data-status'),
            'accepted',
        );
        assert.equal(await accepted(customer, 'customer'), 'true');
        assert.equal(await accepted(customer, 'tutor'), 'true');
        await pause('final', customer);
    } finally {
        await old.close();
    }
}
