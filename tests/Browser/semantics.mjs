import assert from 'node:assert/strict';
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { copy } from './language.mjs';

const samples = [];
const controls = [
    'button',
    'link',
    'textbox',
    'checkbox',
    'combobox',
    'dialog',
];

function property(node, name) {
    return node.properties?.find((p) => p.name === name)?.value.value;
}

// Inspect Chromium's computed accessibility tree. Keep only counts in evidence.
export async function checkTree(page, locale, screen, existingSession) {
    const label = locale + ' ' + screen;
    assert.equal(
        await page.locator('html').getAttribute('lang'),
        locale,
        label,
    );
    const session =
        existingSession ?? (await page.context().newCDPSession(page));
    try {
        const { nodes } = await session.send('Accessibility.getFullAXTree');
        // CDP sends a flat list by depth. Follow childIds in reading order,
        // including through ignored wrappers around named regions.
        const byId = new Map(nodes.map((node) => [node.nodeId, node]));
        const exposed = [];
        function visit(node) {
            if (!node.ignored) exposed.push(node);
            for (const id of node.childIds ?? []) visit(byId.get(id));
        }
        for (const node of nodes) if (!byId.has(node.parentId)) visit(node);
        assert.equal(exposed.length, nodes.filter((n) => !n.ignored).length);
        const role = (value) =>
            exposed.filter((node) => node.role.value === value);
        const interactive = exposed.filter((node) =>
            controls.includes(node.role.value),
        );
        for (const node of interactive) {
            assert.ok(
                node.name?.value.trim(),
                label + ' unnamed ' + node.role.value,
            );
        }
        const levels = role('heading').map((node) => property(node, 'level'));
        const dialogs = role('dialog').length;
        if (dialogs) {
            assert.equal(dialogs, 1, label);
            assert.ok(levels.includes(2), label + ' dialog heading');
        } else {
            assert.equal(role('main').length, 1, label);
            assert.equal(levels.filter((n) => n === 1).length, 1, label);
            assert.equal(levels[0], 1, label);
            if (screen !== '404') {
                assert.ok(
                    role('navigation').some((node) => node.name?.value),
                    label,
                );
            }
        }
        for (const level of levels) {
            if (level > 2)
                assert.ok(
                    levels.includes(level - 1),
                    label + ' heading levels',
                );
        }
        const polite = role('status').filter(
            (node) => property(node, 'live') === 'polite',
        );
        const alerts = role('alert').filter(
            (node) => property(node, 'live') === 'assertive',
        );
        if (screen === 'assistant-error') assert.ok(alerts.length, label);
        if (screen === 'register') {
            const invalid = role('textbox').filter(
                (node) => String(property(node, 'invalid')) === 'true',
            );
            assert.ok(
                invalid.length >= 3 && alerts.length >= 3,
                label + ' validation errors',
            );
            assert.ok(
                invalid.every((node) => node.description?.value),
                label + ' error descriptions',
            );
            assert.ok(
                role('button').some(
                    (node) =>
                        node.name.value === copy[locale].access.googleContinue,
                ),
                label + ' Google sign-in',
            );
        }
        if (screen.endsWith('-verify')) {
            assert.ok(
                role('textbox').some(
                    (node) => node.name.value === copy[locale].access.smsCode,
                ),
                label + ' code label',
            );
            assert.ok(polite.length, label + ' resend status');
            assert.equal(
                await page
                    .locator('input[autocomplete="one-time-code"]')
                    .count(),
                1,
                label,
            );
        }
        if (screen === 'assistant') {
            assert.equal(dialogs, 1, label);
            assert.ok(
                role('textbox').some(
                    (node) => node.name.value === copy[locale].ai.aiMessage,
                ),
                label + ' input name',
            );
            assert.ok(
                polite.some((node) => property(node, 'atomic') === true),
                label + ' completed reply',
            );
            assert.equal(
                await page
                    .locator(
                        '[role=dialog] [role=status] [lang="' + locale + '"]',
                    )
                    .textContent(),
                copy[locale].published.faqAccountA,
            );
        }
        if (screen === 'translation') {
            assert.ok(
                polite.length >= 4,
                label + ' translated article statuses',
            );
            const statuses = await page
                .locator('article [role=status][aria-atomic=true]')
                .allTextContents();
            assert.equal(statuses.length, 4, label);
            assert.ok(
                statuses.every((text) => text.trim()),
                label,
            );
        }
        samples.push({
            screen,
            locale,
            controls: interactive.length,
            levels,
            dialogs,
            polite: polite.length,
            alerts: alerts.length,
        });
    } finally {
        if (!existingSession) await session.detach();
    }
}

export function recordTrees(dir, suite) {
    assert.ok(samples.length);
    writeFileSync(
        join(dir, 'accessibility-' + suite + '.json'),
        JSON.stringify(samples, null, 2),
        { mode: 0o600 },
    );
    console.log('Chromium accessibility trees checked', samples.length);
}

// Traverse real tab stops, including any between the start and target.
export async function tabTo(page, target, reverse = false) {
    for (let step = 0; step < 40; step++) {
        if (await target.evaluate((el) => el === document.activeElement))
            return;
        await page.keyboard.press(reverse ? 'Shift+Tab' : 'Tab');
        const visible = await page.evaluate(async () => {
            await new Promise(requestAnimationFrame);
            const el = document.activeElement;
            const box = el.getBoundingClientRect();
            const hit = document.elementFromPoint(
                box.x + box.width / 2,
                box.y + box.height / 2,
            );
            const css = getComputedStyle(el);
            return (
                el !== document.body &&
                el.contains(hit) &&
                css.outlineStyle !== 'none' &&
                parseFloat(css.outlineWidth) >= 1
            );
        });
        assert.ok(
            visible,
            'A keyboard target must show focus and remain unobscured',
        );
    }
    assert.fail('Keyboard navigation could not reach the requested control');
}
