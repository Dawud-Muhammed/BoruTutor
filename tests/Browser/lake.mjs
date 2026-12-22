import assert from 'node:assert/strict';

// Native inputs must work before or without the enhancement. The normal
// suite also runs on machines with software-only WebGL.
export async function checkBook(page) {
    const poster = page.locator('.living-book img');
    const canvas = page.locator('.living-book canvas[data-ready]');
    const input = page.locator('input[name=subject]');
    await poster.evaluate((img) => img.decode());
    const before = await poster.boundingBox();
    assert.ok(before?.height > 0);
    if (await canvas.count()) {
        const supported = await canvas.evaluate((el) => {
            const ext = el
                .getContext('webgl2')
                .getExtension('WEBGL_lose_context');
            if (!ext) return false;
            el.addEventListener(
                'webglcontextlost',
                () => {
                    setTimeout(() => ext.restoreContext(), 350);
                },
                { once: true },
            );
            ext.loseContext();
            return true;
        });
        if (supported) {
            await canvas.waitFor({ state: 'detached' });
            await canvas.waitFor();
        }
        for (let cycle = 0; cycle < 2; cycle++) {
            await page.emulateMedia({ reducedMotion: 'reduce' });
            await canvas.waitFor({ state: 'detached' });
            await page.emulateMedia({ reducedMotion: 'no-preference' });
            await canvas.waitFor();
        }
    }
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await canvas.waitFor({ state: 'detached' });
    assert.equal(
        await poster.evaluate((el) => getComputedStyle(el).opacity),
        '1',
    );
    assert.equal((await poster.boundingBox()).height, before.height);
    await input.fill('Mathematics');
    await input.press('Escape');
    assert.equal(await input.inputValue(), 'Mathematics');
    await input.fill('');
    await page.emulateMedia({ reducedMotion: 'no-preference' });
}
