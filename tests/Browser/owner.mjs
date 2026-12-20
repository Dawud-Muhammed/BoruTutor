import assert from 'node:assert/strict';
import { join } from 'node:path';
import { setTheme } from './accessibility.mjs';
import { languages, selectLanguage } from './language.mjs';
import { inspectLocalized } from './layout.mjs';
import { checkTree, tabTo } from './semantics.mjs';

export const control = (page, id) =>
    page.locator('[data-test="' + id + '"]').first();
export const simulated = process.env.AI_ASSISTANT_ENABLED === 'true';

export async function openSettings(owner, path) {
    const link = owner.locator('a[href="' + path + '"]:visible').first();
    await link.press('Enter');
    await owner.waitForURL((url) => url.pathname === path);
    await owner.locator('main h1').waitFor();
    assert.equal(
        await owner.getByTestId('assistant-open').count(),
        Number(simulated),
    );
}

export async function review(owner, name, verify) {
    await owner.evaluate(() =>
        window.scrollTo({ top: 0, behavior: 'instant' }),
    );
    await owner.evaluate(() => document.fonts.ready);
    await owner.screenshot({
        path: join(process.env.EVIDENCE_DIR, name + '.png'),
        animations: 'disabled',
        mask: [
            owner.locator(
                'input[name=mobile],input[type=password],input[name=code]',
            ),
            owner.getByText(/251.*[•]/),
        ],
    });
    let previous = 'system';
    for (const appearance of ['dark', 'light', 'system']) {
        await setTheme(owner, 'en', previous, appearance);
        previous = appearance;
        await owner
            .locator('html[data-appearance="' + appearance + '"]')
            .waitFor();
        await verify();
    }
    // Switch the interface language independently of draft language or terms.
    for (const locale of Object.keys(languages)) {
        if (locale !== 'en')
            await selectLanguage(owner, locale, { keyboard: true });
        await inspectLocalized(owner, locale, name);
        await verify();
    }
    await selectLanguage(owner, 'en', { keyboard: true });
}

export async function post(page, path, data, csrf = true) {
    assert.ok(path.startsWith('/owner/'));
    const headers = { Accept: 'application/json' };
    if (csrf) {
        const cookie = (await page.context().cookies()).find(
            (c) => c.name === 'XSRF-TOKEN',
        );
        assert.ok(cookie);
        headers['X-XSRF-TOKEN'] = decodeURIComponent(cookie.value);
    }
    return page.request.post(path, { data, headers, maxRedirects: 0 });
}

export async function submit(owner, button, path) {
    const [response] = await Promise.all([
        owner.waitForResponse(
            (r) =>
                r.request().method() === 'POST' &&
                new URL(r.url()).pathname === path,
        ),
        button.press('Enter'),
    ]);
    assert.ok([302, 303].includes(response.status()), path);
}

export async function confirm(owner, name, path, reason = 'correction') {
    const button = control(owner, name);
    await button.press('Enter');
    const dialog = owner.getByRole('dialog');
    await dialog.waitFor();
    if (name === 'content-publish' || name === 'fee-publish') {
        await owner.keyboard.press('Escape');
        await dialog.waitFor({ state: 'detached' });
        await owner.locator('[data-test="' + name + '"]:focus').waitFor();
        await button.press('Enter');
        await dialog.waitFor();
    }
    await checkTree(owner, 'en', name);
    const why = dialog.locator('select[name=reason]');
    await why.focus();
    await why.selectOption(reason);
    const accept = control(dialog, 'confirm-access');
    await tabTo(owner, accept);
    await submit(owner, accept, path);
    await dialog.waitFor({ state: 'detached' });
    assert.equal(
        await owner.locator('main [role=alert]:visible').count(),
        0,
        name,
    );
}

export async function audit(owner, action) {
    await openSettings(owner, '/owner/audit');
    const entry = owner
        .locator('[data-event="' + action + '"]:visible')
        .first();
    await entry.waitFor();
    assert.ok((await entry.innerText()).trim().length);
    assert.notEqual((await entry.innerText()).trim(), action);
}
