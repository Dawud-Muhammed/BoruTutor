import assert from 'node:assert/strict';
import { copy } from './language.mjs';
import {
    audit,
    confirm,
    control,
    openSettings,
    post,
    review,
    simulated,
} from './owner.mjs';

const path = '/owner/commission';
const publish = path + '/publish';
const field = (page, name) => control(page, 'fee-' + name);

async function verifyAmounts(owner, expected) {
    const labels = ['total', 'commission', 'net'];
    for (const [index, amount] of expected.entries()) {
        const result = field(owner, labels[index]);
        await result.waitFor();
        assert.equal(await result.getAttribute('data-santim'), String(amount));
        const shown = await result.innerText();
        assert.match(shown, /ETB/);
        assert.ok(shown.includes(String(amount / 100)));
    }
}

async function preview(owner, version, percentage, commission) {
    const expected = [80000, commission, 80000 - commission];
    await field(owner, 'amount').fill('800');
    const [response] = await Promise.all([
        owner.waitForResponse(
            (r) => new URL(r.url()).pathname === path + '/preview',
        ),
        field(owner, 'preview').press('Enter'),
    ]);
    assert.equal(response.status(), 200);
    const terms = await response.json();
    assert.equal(terms.version, version);
    assert.equal(terms.rateBps, percentage * 100);
    assert.equal(terms.rounding, 'half_up');
    assert.deepEqual([terms.total, terms.commission, terms.net], expected);
    await verifyAmounts(owner, expected);
    return terms.review;
}

async function activate(owner, version) {
    await confirm(owner, 'fee-publish', publish);
    await owner
        .locator('[data-test=fee-active][data-version="' + version + '"]')
        .waitFor();
}

export async function commission(owner, staff) {
    await openSettings(owner, path);
    await owner.locator('[data-test=fee-active][data-version="0"]').waitFor();
    await field(owner, 'rate').fill('5');
    await field(owner, 'rounding').selectOption('half_up');
    if (simulated) {
        await owner.route(
            '**' + path + '/preview',
            (route) => route.fulfill({ status: 423, json: {} }),
            { times: 1 },
        );
        await field(owner, 'amount').fill('800');
        await field(owner, 'preview').press('Enter');
        await owner.locator('[data-test=fee-error]:focus').waitFor();
        const error = field(owner, 'error');
        assert.ok(
            (await error.innerText()).includes(copy.en.access.confirmHint),
        );
        const link = error.getByRole('link', {
            name: copy.en.access.confirmPassword,
        });
        assert.equal(await link.getAttribute('href'), path);
        assert.equal(await field(owner, 'publish').count(), 0);
    }
    const token = await preview(owner, 1, 5, 4000);
    assert.ok(token);
    if (!simulated) {
        await activate(owner, 1);
        return;
    }
    await review(owner, 'commission', () =>
        verifyAmounts(owner, [80000, 4000, 76000]),
    );
    assert.equal(
        await field(owner, 'active').getAttribute('data-version'),
        '0',
    );
    const payload = { review: token, reason: 'correction' };
    assert.equal((await post(staff, publish, payload)).status(), 403);
    assert.equal((await post(owner, publish, payload, false)).status(), 419);
    await activate(owner, 1);
    const stale = await post(owner, publish, payload);
    assert.equal(stale.status(), 422);
    assert.ok((await stale.json()).errors.version);

    await field(owner, 'rounding').selectOption('half_up');
    await field(owner, 'amount').fill('800');
    for (const rate of ['-1', '100.001']) {
        await field(owner, 'rate').fill(rate);
        const [bad] = await Promise.all([
            owner.waitForResponse(
                (r) => new URL(r.url()).pathname === path + '/preview',
            ),
            field(owner, 'preview').press('Enter'),
        ]);
        assert.equal(bad.status(), 422);
        await field(owner, 'error').waitFor();
        assert.equal(await field(owner, 'publish').isVisible(), false);
    }
    await field(owner, 'rate').fill('8');
    await preview(owner, 2, 8, 6400);
    await activate(owner, 2);
    await field(owner, 'policy').selectOption('1');
    await preview(owner, 1, 5, 4000);
    assert.equal(await field(owner, 'publish').count(), 0);
    assert.equal(
        await field(owner, 'active').getAttribute('data-version'),
        '2',
    );
    await audit(owner, 'eventCommissionPublished');
    console.log(
        'B-17 preview, two policies, stale and unauthorized changes, invalid rates and original figures passed',
    );
}
