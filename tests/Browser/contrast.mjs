import assert from 'node:assert/strict';

// Sample solid CSS colours only. Gradients, transparency and images still
// require manual review. Report tag names and ratios without any page text.
export async function checkContrast(page, screen) {
    const { checked, failures } = await page.evaluate(() => {
        const surface =
            document.querySelector('[role="dialog"][data-state="open"]') ??
            document.body;
        const failures = [];
        let checked = 0;
        function luminance(value) {
            if (!value.startsWith('rgb(')) return;
            const [r, g, b] = value.match(/\d+/g).map((part) => {
                const channel = Number(part) / 255;
                return channel <= 0.04045
                    ? channel / 12.92
                    : ((channel + 0.055) / 1.055) ** 2.4;
            });
            return 0.2126 * r + 0.7152 * g + 0.0722 * b;
        }
        function background(element) {
            for (let node = element; node; node = node.parentElement) {
                const style = getComputedStyle(node);
                if (style.backgroundImage !== 'none' || style.opacity !== '1')
                    return;
                if (style.backgroundColor !== 'rgba(0, 0, 0, 0)') {
                    return luminance(style.backgroundColor);
                }
            }
        }
        function compare(el, colour, minimum, backdrop = el) {
            const a = luminance(colour);
            const b = background(backdrop);
            if (a === undefined || b === undefined) return;
            checked++;
            const ratio = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
            if (ratio < minimum) {
                failures.push({
                    tag: el.tagName,
                    ratio: ratio.toFixed(2),
                    minimum,
                });
            }
        }
        const texts = document.createTreeWalker(surface, NodeFilter.SHOW_TEXT);
        while (texts.nextNode()) {
            const text = texts.currentNode;
            const el = text.parentElement;
            if (
                !text.textContent.trim() ||
                el.offsetWidth < 2 ||
                el.closest(
                    ':disabled, [aria-disabled=true], [aria-hidden=true], .sr-only, select',
                )
            )
                continue;
            const style = getComputedStyle(el);
            const size = parseFloat(style.fontSize);
            const large =
                size >= 24 ||
                (size >= 56 / 3 && Number(style.fontWeight) >= 700);
            compare(el, style.color, large ? 3 : 4.5);
        }
        for (const el of surface.querySelectorAll(
            'input[data-slot=input]:enabled,select:enabled',
        )) {
            const style = getComputedStyle(el);
            if (el.offsetWidth > 1) compare(el, style.borderTopColor, 3);
        }
        for (const el of surface.querySelectorAll(
            'button[aria-label]:enabled:has(svg)',
        )) {
            if (el.offsetWidth > 1) compare(el, getComputedStyle(el).color, 3);
        }
        const focused = surface.querySelector(':focus-visible');
        if (focused && getComputedStyle(focused).outlineStyle !== 'none')
            compare(
                focused,
                getComputedStyle(focused).outlineColor,
                3,
                focused.parentElement,
            );
        return { checked, failures };
    });
    assert.ok(checked > 0, 'Found measurable text on ' + screen);
    if (failures.length) console.error('Contrast', screen, failures);
    assert.deepEqual(failures, []);
    return checked;
}
