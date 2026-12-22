import assert from 'node:assert/strict';
import { join } from 'node:path';
import { checkContrast } from './contrast.mjs';
import { checkMenu } from './language.mjs';
import { checkTree } from './semantics.mjs';

export const widths = [320, 375, 390, 768, 1024, 1440, 1536];
export const layoutChecks = { widths: 0, zoom: 0, spacing: 0, contrast: 0 };

const clear = {
    overflow: false,
    clipped: [],
    overlapping: false,
    unlabelled: 0,
    untranslated: false,
};

// Return only anonymous geometry. Some screens contain private member fields.
async function layout(page) {
    return page.evaluate(async () => {
        await document.fonts.ready;
        await new Promise((resolve) =>
            requestAnimationFrame(() => requestAnimationFrame(resolve)),
        );
        const surface =
            document.querySelector('[role="dialog"][data-state="open"]') ??
            document;
        const visible = (selector) =>
            [...surface.querySelectorAll(selector)].filter(
                // A closed details element can keep cached geometry for hidden descendants.
                (el) => el.offsetWidth > 1 && el.checkVisibility(),
            );
        const controls = visible(
            'button,a[href],[role="alert"],h1,h2,h3,label,#password-hint li',
        );
        // Offscreen suggestions inside the scrollable chat can have coordinates
        // behind the composer. Compare only their painted, interactive areas.
        const clickable = visible('button,a[href]');
        const buttons = clickable.map((el) => {
            const rect = el.getBoundingClientRect();
            const scroller = el.closest('[role="region"]');
            if (!scroller || getComputedStyle(scroller).overflowY !== 'auto')
                return rect;
            const clip = scroller.getBoundingClientRect();
            return {
                top: Math.max(rect.top, clip.top),
                bottom: Math.min(rect.bottom, clip.bottom),
                left: Math.max(rect.left, clip.left),
                right: Math.min(rect.right, clip.right),
            };
        });
        function bounds(index) {
            const el = clickable[index];
            const test = el.dataset.test ?? el.dataset.testid ?? '';
            const { top, left, bottom, right } = buttons[index];
            return {
                tag: el.tagName,
                test: /^[a-z-]{1,60}$/.test(test) ? test : null,
                bounds: [left, top, right, bottom].map(Math.round),
            };
        }
        function overlap() {
            for (const [i, a] of buttons.entries()) {
                for (let j = i + 1; j < buttons.length; j++) {
                    const b = buttons[j];
                    if (
                        Math.min(a.right, b.right) - Math.max(a.left, b.left) >
                            2 &&
                        Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) >
                            2
                    )
                        return [bounds(i), bounds(j)];
                }
            }
            return false;
        }
        return {
            overflow:
                document.documentElement.scrollWidth > window.innerWidth + 1 ||
                (surface !== document &&
                    surface.scrollWidth > surface.clientWidth + 1),
            clipped: controls
                .filter(
                    (el) =>
                        el.clientWidth > 1 &&
                        (el.scrollWidth > el.clientWidth + 2 ||
                            el.scrollHeight > el.clientHeight + 2),
                )
                .map((el) => ({
                    tag: el.tagName,
                    test: el.getAttribute('data-test'),
                    width: [el.clientWidth, el.scrollWidth],
                    height: [el.clientHeight, el.scrollHeight],
                })),
            overlapping: overlap(),
            unlabelled: visible('input:enabled:not([type=hidden])').filter(
                (el) =>
                    el.getAttribute('aria-hidden') !== 'true' &&
                    !el.labels?.length &&
                    !el.getAttribute('aria-label') &&
                    !el.getAttribute('aria-labelledby'),
            ).length,
            untranslated:
                /\b(?:auth|account|mobile|access|google|validation|errors|common)\.[a-z_]+|:(?:mobile|language|time|count|attribute|min)\b/u.test(
                    document.body.innerText,
                ),
        };
    });
}

export async function checkReflow(page, locale, screen) {
    assert.deepEqual(await layout(page), clear, locale + ' ' + screen);
}

// WCAG 1.4.12 specifies user overrides independently of application settings.
async function checkTextSpacing(page, locale, screen) {
    const style = await page.addStyleTag({
        content: `
            * {
                line-height: 1.5 !important;
                letter-spacing: 0.12em !important;
                word-spacing: 0.16em !important;
            }
            p { margin-block-end: 2em !important; }
        `,
    });
    try {
        await checkReflow(page, locale, screen + ' text spacing');
        layoutChecks.spacing++;
    } finally {
        await style.evaluate((el) => el.remove());
    }
}

// Compare the rendered glyphs against the browser's missing-character box.
async function checkEthiopic(page) {
    const supported = await page.evaluate(() => {
        const letters = new Set(
            document.body.innerText.match(/\p{Script=Ethiopic}/gu),
        );
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 48;
        const ctx = canvas.getContext('2d');
        ctx.font = '28px ' + getComputedStyle(document.body).fontFamily;
        const render = (glyph) => {
            ctx.clearRect(0, 0, 48, 48);
            ctx.fillText(glyph, 4, 34);
            return canvas.toDataURL();
        };
        const missing = render('\u{10ffff}');
        return (
            letters.size > 0 &&
            [...letters].every((letter) => render(letter) !== missing)
        );
    });
    assert.ok(supported, 'Ethiopic text rendered without missing glyphs');
}

export async function inspectLocalized(page, locale, screen, dir) {
    await checkTree(page, locale, screen);
    assert.equal(await page.getByRole('main').count(), 1);
    assert.equal(await page.getByRole('heading', { level: 1 }).count(), 1);
    if (screen !== '404') {
        await page.getByRole('navigation', { name: /\S/ }).first().waitFor();
        await page.getByTestId('theme-switcher').first().waitFor();
        await page.getByTestId('accessibility').first().waitFor();
    }
    for (const role of ['button', 'link', 'textbox', 'checkbox']) {
        assert.equal(
            await page.getByRole(role, { name: '', exact: true }).count(),
            0,
            screen + ' has an unnamed ' + role,
        );
    }
    for (const colorScheme of ['dark', 'light']) {
        await page.emulateMedia({ colorScheme });
        await page.waitForFunction(
            (dark) =>
                document.documentElement.classList.contains('dark') === dark,
            colorScheme === 'dark',
        );
        for (const width of widths) {
            await page.setViewportSize({
                width,
                height: width >= 1024 ? 1024 : 812,
            });
            const state = await layout(page);
            layoutChecks.widths++;
            if (
                state.overflow ||
                state.clipped.length ||
                state.overlapping ||
                state.unlabelled ||
                state.untranslated
            ) {
                console.error(
                    'Layout issue',
                    locale,
                    screen,
                    width,
                    colorScheme,
                    state,
                );
                assert.deepEqual(state, clear);
            }
            if (screen === 'welcome') await checkMenu(page, locale);
            if (width === 1536) {
                // Chromium retains the old palette on unpainted, collapsed
                // answers. Expand them so every answer is actually sampled.
                const answers = page.locator('main .site-questions details');
                const previous = await answers.evaluateAll((items) =>
                    items.map((item) => {
                        const open = item.open;
                        item.open = true;
                        return open;
                    }),
                );
                // A details element reports open one frame before the new
                // palette paints. Wait for the visible answer, as in layout().
                if (previous.length)
                    await page.evaluate(
                        () =>
                            new Promise((resolve) =>
                                requestAnimationFrame(() =>
                                    requestAnimationFrame(resolve),
                                ),
                            ),
                    );
                try {
                    layoutChecks.contrast += await checkContrast(
                        page,
                        screen + ' ' + colorScheme,
                    );
                } finally {
                    await answers.evaluateAll(
                        (items, states) =>
                            items.forEach((item, i) => (item.open = states[i])),
                        previous,
                    );
                }
            }
            if (width === 320 && colorScheme === 'light') {
                await checkTextSpacing(page, locale, screen);
            }
            // Capture only a blank registration form with required-field errors.
            if (screen === 'register' && [375, 1536].includes(width)) {
                assert.ok(
                    await page
                        .locator('input')
                        .evaluateAll((inputs) =>
                            inputs.every(
                                (el) => !el.value || el.type === 'hidden',
                            ),
                        ),
                );
                await page.screenshot({
                    path: join(
                        dir,
                        `${locale}-register-${colorScheme}-${width}.png`,
                    ),
                    fullPage: true,
                    animations: 'disabled',
                    mask: [page.locator('input:not([type=hidden])')],
                });
            }
        }
    }
    if (['am', 'ti'].includes(locale)) await checkEthiopic(page);
    // Exercise Chromium's visual zoom independently of the reflow widths above.
    const session = await page.context().newCDPSession(page);
    try {
        await session.send('Emulation.setPageScaleFactor', {
            pageScaleFactor: 2,
        });
        assert.equal(await page.evaluate(() => visualViewport.scale), 2);
        assert.deepEqual(await layout(page), clear);
        layoutChecks.zoom++;
        await session.send('Emulation.setPageScaleFactor', {
            pageScaleFactor: 1,
        });
    } finally {
        await session.detach();
    }
}
