import assert from 'node:assert/strict';
import { join } from 'node:path';
import { work } from './accounts.mjs';
import { copy, languages, selectLanguage } from './language.mjs';
import { checkReflow, inspectLocalized } from './layout.mjs';
import { checkTree, tabTo } from './semantics.mjs';
import { firstNotice, inboxAndSupport } from './inbox.mjs';
import { savePreference } from './accessibility.mjs';

const test = (p, id) => p.locator('[data-test="photo-' + id + '"]');
const avatar = '[data-test=profile-avatar] img';
const endpoint = '/settings/profile/photo';

async function choose(p, file, expectPreview = true) {
    const [picker] = await Promise.all([
        p.waitForEvent('filechooser'),
        test(p, 'open').press('Enter'),
    ]);
    await picker.setFiles(file);
    // File selection resolves before the browser has decoded the image.
    if (expectPreview) {
        await test(p, 'preview').waitFor();
        await p.locator('[data-test="photo-save"]:enabled').waitFor();
    }
}

async function save(p, previous = null) {
    const [response] = await Promise.all([
        p.waitForResponse('**' + endpoint),
        test(p, 'save').press('Enter'),
    ]);
    assert.equal(response.status(), 200);
    assert.deepEqual(await response.json(), { saved: true });
    await p.waitForFunction(
        ({ avatar, previous }) => {
            const image = document.querySelector('main ' + avatar);
            return (
                image?.naturalWidth === 256 &&
                image.getAttribute('src') !== previous
            );
        },
        { avatar, previous },
    );
    return p
        .locator('main ' + avatar)
        .first()
        .getAttribute('src');
}

async function checkAvatars(p, url) {
    const all = p.locator(avatar);
    await all.first().waitFor();
    assert.ok((await all.count()) >= 2);
    for (const image of await all.all())
        assert.equal(await image.getAttribute('src'), url);
}

async function enlarged(p, dir) {
    await p.getByTestId('accessibility').first().press('Enter');
    const panel = p.getByRole('dialog');
    await savePreference(p, () =>
        panel.locator('select[name=textSize]').selectOption('200'),
    );
    for (const field of ['contrast', 'reducedMotion', 'spacing']) {
        await savePreference(p, () =>
            panel.locator('input[name=' + field + ']').check(),
        );
    }
    await p.keyboard.press('Escape');
    await panel.waitFor({ state: 'detached' });
    await p.setViewportSize({ width: 320, height: 875 });
    await checkReflow(p, 'en', 'photo editor with enlarged type');
    await p.screenshot({
        path: join(dir, 'large-editor.png'),
        fullPage: true,
        mask: [p.locator('input:not([type=range]),bdi')],
    });
    await p.setViewportSize({ width: 1440, height: 920 });
    await p.getByTestId('accessibility').first().press('Enter');
    await savePreference(p, () =>
        panel.getByTestId('reset-preferences').press('Enter'),
    );
    await p.keyboard.press('Escape');
    await panel.waitFor({ state: 'detached' });
}

async function edit(p, file, dir) {
    await choose(p, file);
    const preview = test(p, 'preview');
    await preview.waitFor();
    const zoom = p.locator('#photo-zoom');
    await test(p, 'open').focus();
    await tabTo(p, zoom);
    await zoom.press('End');
    await p.keyboard.press('Tab');
    await p.locator('#photo-x:focus').press('Home');
    await p.keyboard.press('Tab');
    await p.locator('#photo-y:focus').press('End');
    await test(p, 'rotate').press('Enter');
    await test(p, 'reset').press('Enter');
    assert.equal(await zoom.inputValue(), '100');
    await zoom.press('PageUp');
    await p.locator('#photo-x').press('End');
    const x = await p.locator('#photo-x').inputValue();
    assert.equal(x, '100');
    for (const code of Object.keys(languages)) {
        if (code !== 'en') await selectLanguage(p, code, { keyboard: true });
        assert.equal(await p.locator('#photo-x').inputValue(), x);
        await preview.getByAltText(copy[code].photo.photoPreview).waitFor();
        await inspectLocalized(p, code, 'photo-editor');
    }
    await selectLanguage(p, 'en', { keyboard: true });
    await p.screenshot({
        path: join(dir, 'editor.png'),
        fullPage: true,
        mask: [p.locator('input:not([type=range]),bdi')],
    });
    await enlarged(p, dir);
    const progress = p
        .locator('progress')
        .or(p.getByText(copy.en.photo.photoProcessing, { exact: true }));
    await p.route(
        '**' + endpoint,
        async (route) => {
            await progress.first().waitFor({ state: 'attached' });
            await route.continue();
        },
        { times: 1 },
    );
    const url = await save(p);
    const result = await p.request.get(url);
    assert.equal(result.status(), 200);
    assert.ok(result.headers()['cache-control'].includes('no-store'));
    assert.equal(result.headers()['content-type'], 'image/jpeg');
    const red = await p
        .locator('main ' + avatar)
        .first()
        .evaluate((img) => {
            const ctx = document.createElement('canvas').getContext('2d');
            ctx.drawImage(img, 0, 0, 1, 1);
            return ctx.getImageData(0, 0, 1, 1).data[0];
        });
    assert.ok(
        red < 60,
        'the saved derivative matches the right-hand blue crop',
    );
    console.log(
        'Keyboard crop, pixel check, rotation, zoom, progress and six locales passed',
        (await result.body()).length,
        'bytes',
    );
    return url;
}

async function replace(p, file, url) {
    await choose(
        p,
        {
            ...file,
            name: 'not-an-image.png',
            buffer: Buffer.from('invalid'),
        },
        false,
    );
    const error = test(p, 'error');
    await error.filter({ hasText: copy.en.photo.photoInvalid }).waitFor();
    await selectLanguage(p, 'am', { keyboard: true });
    assert.equal(await error.innerText(), copy.am.photo.photoInvalid);
    assert.equal(await error.getAttribute('role'), 'alert');
    await selectLanguage(p, 'en', { keyboard: true });
    await choose(p, { ...file, name: 'rejected.php.png' });
    const [failure] = await Promise.all([
        p.waitForResponse('**' + endpoint),
        test(p, 'save').press('Enter'),
    ]);
    assert.equal(failure.status(), 422);
    await error.waitFor();
    await choose(p, file);
    await p.route('**' + endpoint, (route) => route.abort('failed'), {
        times: 1,
    });
    await test(p, 'save').press('Enter');
    await error.filter({ hasText: copy.en.common.offline }).waitFor();
    assert.equal((await p.request.get(url)).status(), 200);
    await checkAvatars(p, url);
    await p.locator('#photo-x').press('Home');
    const replacement = await save(p, url);
    assert.notEqual(replacement, url);
    assert.equal((await p.request.get(url)).status(), 404);
    await choose(p, file);
    await test(p, 'cancel').press('Enter');
    await p.locator('[data-test=photo-open]:focus').waitFor();
    await checkAvatars(p, replacement);
    console.log(
        'Broken, rejected and interrupted uploads preserved the photo. Retry, replacement and cancel passed',
    );
    return replacement;
}

export async function photos(p, other, id, dir) {
    await p.goto('/settings/profile');
    await test(p, 'open').waitFor();
    const data = await p.evaluate(() => {
        const canvas = document.createElement('canvas');
        canvas.width = 640;
        canvas.height = 320;
        const c = canvas.getContext('2d');
        c.fillStyle = '#b83e1b';
        c.fillRect(0, 0, 320, 320);
        c.fillStyle = '#1455ff';
        c.fillRect(320, 0, 320, 320);
        return canvas.toDataURL().split(',')[1];
    });
    const file = {
        name: 'portrait.png',
        mimeType: 'image/png',
        buffer: Buffer.from(data, 'base64'),
    };
    const url = await edit(p, file, dir);
    await checkAvatars(p, url);
    work();
    for (const path of ['/', '/dashboard', '/settings/profile']) {
        await p.goto(path);
        // On the public page the second identity is inside the account menu.
        // Verify both locations and make sure no private avatar becomes a listing.
        if (path === '/') {
            await p.setViewportSize({ width: 1440, height: 920 });
            await p.locator('header ' + avatar).waitFor();
            await p.locator('header .site-account').press('Enter');
            await p.locator('[role=menu] ' + avatar).waitFor();
            assert.equal(await p.locator('main ' + avatar).count(), 0);
        }
        await checkAvatars(p, url);
        if (path === '/') {
            await p.keyboard.press('Escape');
            await p.locator('.site-account:focus').waitFor();
            await p.setViewportSize({ width: 390, height: 844 });
            await p.locator('.site-mobile').press('Enter');
            const photo = p.locator('[role=dialog] ' + avatar);
            await photo.waitFor();
            assert.equal(await photo.getAttribute('src'), url);
            await p.keyboard.press('Escape');
            await p.locator('.site-mobile:focus').waitFor();
            await p.setViewportSize({ width: 1440, height: 920 });
        }
    }
    assert.equal((await other.request.get(url)).status(), 404);
    assert.equal(
        (
            await other.request.delete(endpoint, {
                data: { revision: 1 },
                headers: { Accept: 'application/json' },
            })
        ).status(),
        419,
    );
    const attempted = await other.evaluate(
        async ({ id, endpoint }) => {
            const token = document.cookie
                .split('; ')
                .find((v) => v.startsWith('XSRF-TOKEN='))
                .slice('XSRF-TOKEN='.length);
            return (
                await fetch(endpoint, {
                    method: 'DELETE',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Photo-Scope': String(id),
                        'X-XSRF-TOKEN': decodeURIComponent(token),
                    },
                    body: JSON.stringify({ revision: 1 }),
                })
            ).status;
        },
        { id, endpoint },
    );
    assert.equal(attempted, 403);
    await firstNotice(p, other, id);
    const stale = await p.context().newPage();
    stale.setDefaultTimeout(9000);
    await stale.goto('/settings/profile');
    await choose(stale, file);
    const replacement = await replace(p, file, url);
    const [conflict] = await Promise.all([
        stale.waitForResponse('**' + endpoint),
        test(stale, 'save').press('Enter'),
    ]);
    assert.equal(conflict.status(), 409);
    await test(stale, 'error').waitFor();
    await stale.close();
    await test(p, 'remove').press('Enter');
    await test(p, 'confirm').waitFor();
    await checkTree(p, 'en', 'photo-removal');
    await p.keyboard.press('Escape');
    await p.locator('[data-test=photo-remove]:focus').waitFor();
    await test(p, 'remove').press('Enter');
    await test(p, 'confirm').press('Enter');
    await p
        .locator('main [data-test=profile-avatar]')
        .getByText('DM', { exact: true })
        .waitFor();
    assert.equal(await p.locator(avatar).count(), 0);
    assert.equal((await p.request.get(replacement)).status(), 404);
    work();
    await p.goto('/dashboard');
    assert.equal(await p.locator(avatar).count(), 0);
    console.log(
        'Private reads, cross-account changes, CSRF, stale saves, revocation, removal and initials passed',
    );
    await inboxAndSupport(p);
}
