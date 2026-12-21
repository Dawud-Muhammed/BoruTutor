import assert from 'node:assert/strict';
import { join } from 'node:path';
import { control } from './owner.mjs';

// Only the upload fixture is drawn. All previews and public pages are
// rendered by the real application using the processed media responses.
async function fixture(page, slot) {
    const encoded = await page.evaluate((type) => {
        const art = type === 'hero';
        const canvas = document.createElement('canvas');
        canvas.width = art ? 1200 : 320;
        canvas.height = art ? 1000 : 320;
        const c = canvas.getContext('2d');
        const blue = '#1455ff',
            navy = '#072f89',
            sun = '#f4773d';
        function circle(x, y, r, color) {
            c.fillStyle = color;
            c.beginPath();
            c.arc(x, y, r, 0, 2 * Math.PI);
            c.fill();
        }
        function line(x, y, a, b, w, color) {
            c.lineCap = 'round';
            c.lineWidth = w;
            c.strokeStyle = color;
            c.beginPath();
            c.moveTo(x, y);
            c.lineTo(a, b);
            c.stroke();
        }
        if (art) {
            circle(600, 465, 415, '#eaf2ff');
            circle(210, 390, 45, sun);
            circle(946, 136, 33, blue);
            circle(1094, 365, 15, navy);
            line(95, 816, 1105, 816, 28, navy);
            line(213, 842, 182, 965, 23, navy);
            line(987, 842, 1018, 965, 23, navy);
            for (let i = 0; i < 3; i++) {
                line(
                    100 + i * 22,
                    768 - 59 * i,
                    305 + i * 22,
                    768 - 59 * i,
                    50,
                    [blue, sun, navy][i],
                );
                line(
                    114 + i * 22,
                    768 - 59 * i,
                    305 + i * 22,
                    768 - 59 * i,
                    31,
                    '#fff',
                );
            }
            line(936, 747, 1062, 747, 66, sun);
            line(999, 718, 1062, 540, 27, blue);
            line(971, 718, 949, 554, 24, navy);
            c.translate(217, 49);
            c.scale(2.4, 2.4);
        }
        const inside = type === 'favicon';
        if (inside) circle(160, 160, 158, blue);
        circle(160, 107, inside ? 52 : 48, sun);
        for (const scale of [-1, 1]) {
            c.save();
            c.translate(160, 0);
            c.scale(scale, 1);
            c.fillStyle = inside ? '#fff' : scale === 1 ? blue : navy;
            c.beginPath();
            c.moveTo(6, 174);
            c.quadraticCurveTo(62, 126, inside ? 117 : 146, 131);
            c.lineTo(inside ? 117 : 146, 228);
            c.quadraticCurveTo(53, 229, 6, 276);
            c.fill();
            if (!inside) {
                line(35, 190, 103, 165, 9, '#fff');
                line(35, 218, 87, 200, 9, '#fff');
            }
            c.restore();
        }
        return canvas.toDataURL('image/png').split(',')[1];
    }, slot);
    return {
        name: 'sample-' + slot + '.png',
        mimeType: 'image/png',
        buffer: Buffer.from(encoded, 'base64'),
    };
}

export async function checkBrand(guest, published) {
    const logo = guest.locator('header .brand img').first();
    const hero = guest.locator('.student img').first();
    await logo.waitFor();
    await hero.waitFor({ state: 'attached' });
    const icon = guest.locator('link[rel=icon]#site-icon');
    const iconUrl = await icon.getAttribute('href');
    const logoUrl = await logo.getAttribute('src');
    await logo.evaluate((el) => el.decode());
    await hero.evaluate((el) => el.decode());
    const heroUrl = await hero.evaluate(
        (el) => new URL(el.currentSrc).pathname,
    );
    if (published) {
        assert.match(logoUrl, /^\/brand\/\d+\/logo$/);
        const path = logoUrl.slice(0, -4);
        assert.equal(iconUrl, path + 'favicon');
        assert.equal(
            await guest.locator('#site-icon-small').getAttribute('href'),
            path + 'favicon_small',
        );
        assert.ok(
            ['hero', 'hero_small', 'hero_png'].some(
                (key) => heroUrl === path + key,
            ),
        );
    } else {
        assert.equal(iconUrl, '/favicon.svg');
        assert.equal(logoUrl, '/favicon.svg');
        assert.match(heroUrl, /^\/images\/student-/);
    }
    const size = await guest.evaluate(async (url) => {
        const image = new Image();
        image.src = url;
        await image.decode();
        return image.naturalWidth;
    }, iconUrl);
    if (published) assert.equal(size, 64);
}

export async function stageBrand(owner, guest) {
    const panel = control(owner, 'branding-panel');
    const toggle = panel.locator(':scope > summary');
    if (!(await panel.evaluate((el) => el.open))) await toggle.press('Enter');
    const images = control(owner, 'brand-preview');
    for (const slot of ['logo', 'favicon', 'hero']) {
        await panel.locator('[name=slot]').selectOption(slot);
        await control(owner, 'brand-upload').setInputFiles(
            await fixture(owner, slot),
        );
        const save = control(owner, 'brand-save');
        await save.waitFor();
        if (slot === 'logo') {
            const zoom = panel.locator('#photo-zoom');
            await zoom.press('ArrowRight');
            assert.equal(await zoom.inputValue(), '101');
            await zoom.press('Home');
        }
        const [res] = await Promise.all([
            owner.waitForResponse(
                (r) =>
                    r.request().method() === 'POST' &&
                    new URL(r.url()).pathname === '/owner/branding/draft',
            ),
            save.press('Enter'),
        ]);
        assert.ok(
            [302, 303].includes(res.status()),
            slot + ' returned ' + res.status(),
        );
        await save.waitFor({ state: 'detached' });
        const key = {
            logo: 'logo',
            favicon: 'favicon_small',
            hero: 'hero_small',
        }[slot];
        await images
            .locator('img[src^="/owner/branding/"][src$="/' + key + '"]')
            .first()
            .waitFor();
    }
    await images.scrollIntoViewIfNeeded();
    assert.equal(await images.locator('figure').count(), 2);
    const photos = images.locator('img');
    assert.equal(await photos.count(), 6);
    await photos.evaluateAll(async (imgs) => {
        await document.fonts.ready;
        await Promise.all(imgs.map((image) => image.decode()));
    });
    await images.locator('xpath=..').screenshot({
        path: join(process.env.EVIDENCE_DIR, 'brand-preview.png'),
        animations: 'disabled',
    });
    const privateImage = await photos.first().getAttribute('src');
    const denied = await guest.request.get(
        new URL(privateImage, guest.url()).href,
        { maxRedirects: 0 },
    );
    assert.ok([302, 401, 403].includes(denied.status()));
    const privatePath = privateImage.replace('/owner/branding/', '/brand/');
    assert.equal(
        (
            await guest.request.get(new URL(privatePath, guest.url()).href)
        ).status(),
        404,
    );
    await guest.reload();
    await checkBrand(guest, false);
    await toggle.press('Enter');
    assert.equal(await panel.evaluate((el) => el.open), false);
}
