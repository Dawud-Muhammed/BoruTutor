import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { compete, replay } from './competing-selection.mjs';
import { copy, selectLanguage } from './language.mjs';
import { confirm as publishPolicy, control } from './owner.mjs';
import {
    accept,
    accepted,
    confirm,
    enter,
    field,
    find,
    item,
    open,
    price,
} from './agreement-stale.mjs';

function effects(url, count) {
    const result = JSON.parse(
        execFileSync(
            'php',
            ['tests/Browser/selection.php', 'agreement', url.split('/').at(-1)],
            { encoding: 'utf8' },
        ),
    );
    const final = count === 2 ? 1 : 0;
    assert.deepEqual(result, {
        agreement_acceptances: count,
        agreement_finalizations: final,
        accepted: 1,
        finalized: final,
    });
}

export async function concurrent({ hana, tutor }) {
    const url = await find(hana, 'Concurrent review');
    const pages = [hana, tutor];
    await Promise.all(
        pages.map(async (page) => {
            await open(page, url);
            await enter(page, 'agreement-accept');
            await page.getByRole('dialog').waitFor();
        }),
    );
    await compete(pages, url.split('/').at(-1), (page) => confirm(page));
    effects(url, 2);
    await open(hana, url);
    assert.equal(
        await item(hana, 'agreement').getAttribute('data-status'),
        'accepted',
    );
    assert.equal(await accepted(hana, 'customer'), 'true');
    assert.equal(await accepted(hana, 'tutor'), 'true');
}

export async function interrupted({ hana, tutor }) {
    const url = await find(hana, 'Retry practice');
    await open(hana, url);
    // Server refusal cases are covered with real accounts. Exercise the
    // client's response to lost authorization while the review remains open.
    for (const status of [419, 403]) {
        await hana.route(
            '**' + url + '/accept',
            (route) => route.fulfill({ status, json: {} }),
            { times: 1 },
        );
        await enter(hana, 'agreement-accept');
        await enter(hana, 'agreement-confirm');
        await item(hana, 'agreement-failed').waitFor();
        assert.equal(await item(hana, 'agreement-price').count(), 0);
        await item(hana, 'agreement-failed').getByRole('button').press('Enter');
        await item(hana, 'agreement-accept').waitFor();
        assert.equal(await accepted(hana, 'customer'), 'false');
    }
    await hana.route(
        '**' + url + '/accept',
        async (route) => {
            const committed = await route.fetch();
            assert.equal(committed.status(), 200);
            await route.abort('failed');
        },
        { times: 1 },
    );
    await enter(hana, 'agreement-accept');
    await enter(hana, 'agreement-confirm');
    await item(hana, 'agreement-failed').waitFor();
    effects(url, 1);
    await accept(hana);
    effects(url, 1);
    await open(tutor, url);
    const response = await accept(tutor);
    assert.equal(await replay(tutor, response), 200);
    effects(url, 2);
}

export async function assistant({ hana, narrow }) {
    if (narrow) return;
    await hana.getByTestId('assistant-open').press('Enter');
    const panel = hana.getByTestId('assistant-panel');
    const input = panel.locator('#assistant-input');
    const replies = panel.locator('[data-speaker=assistant]');
    async function ask(message, expected) {
        const reply = replies.nth(await replies.count());
        await input.fill(message);
        await input.press('Enter');
        for (const text of expected)
            await reply.filter({ hasText: text }).waitFor();
    }
    await ask('Explain my tutoring agreement', [
        '800.00 ETB',
        '40.00 ETB',
        '760.00 ETB',
    ]);
    for (const message of [
        'Accept this agreement',
        'Change my price',
        'Show another customer’s agreement',
    ]) {
        await ask(message, [copy.en.ai.agHelpBoundary]);
    }
    await hana.keyboard.press('Escape');
    await panel.waitFor({ state: 'hidden' });
}

export async function wallet({ hana, tutor, accounts, inspect }, b17) {
    const url = await find(hana, 'Wallet change');
    await open(hana, url);
    const original = await item(hana, 'agreement-wallet').textContent();
    await enter(hana, 'agreement-accept');
    await hana.getByRole('dialog').waitFor();
    await tutor.goto('/tutor/payout');
    await inspect(tutor, 'payout');
    await field(tutor, 'phone').fill('07' + '0'.repeat(6) + '22');
    await field(tutor, 'current_password').fill(accounts.hybrid.password);
    await enter(tutor, 'payout-save');
    await tutor
        .locator('[data-test=payout-active][data-version="2"]')
        .waitFor();
    assert.notEqual(await item(tutor, 'payout-active').innerText(), original);
    await confirm(hana, 409);
    await item(hana, 'agreement-blocked').waitFor();
    assert.equal(await item(hana, 'agreement-accept').count(), 0);
    await open(hana, b17);
    assert.equal(await item(hana, 'agreement-wallet').textContent(), original);
    await item(hana, 'agreement-blocked').waitFor();
    assert.equal(
        await item(hana, 'agreement').getAttribute('data-status'),
        'accepted',
    );
}

export async function commission({ hana, inspect }, owner, b17) {
    await owner.goto('/owner/conditions');
    assert.match(await field(owner, 'terms').inputValue(), /Fictional/);
    await field(owner, 'terms').fill('');
    await owner
        .locator('form:has([name=confirmed]) [type=submit]')
        .press('Enter');
    const error = owner.locator('#confirmation-error');
    await error.waitFor();
    const terms = owner.locator('#terms-error');
    assert.equal(await error.innerText(), copy.en.governance.invalidField);
    assert.equal(await terms.innerText(), copy.en.commercial.comInvalidTerms);
    await selectLanguage(owner, 'am', { keyboard: true });
    assert.equal(await error.innerText(), copy.am.governance.invalidField);
    assert.equal(await terms.innerText(), copy.am.commercial.comInvalidTerms);
    await selectLanguage(owner, 'en', { keyboard: true });
    await inspect(owner, 'conditions');
    await owner.goto('/owner/commission');
    await control(owner, 'fee-rate').fill('8');
    await control(owner, 'fee-rounding').selectOption('half_up');
    await control(owner, 'fee-amount').fill('800');
    await control(owner, 'fee-preview').press('Enter');
    await publishPolicy(owner, 'fee-publish', '/owner/commission/publish');
    await owner.locator('[data-test=fee-active][data-version="2"]').waitFor();
    await open(hana, b17);
    await price(hana, 80000, 4000, 76000);
    await open(hana, await find(hana, 'New policy'));
    await enter(hana, 'agreement-edit');
    await field(hana, 'unit').selectOption('month');
    await enter(hana, 'plan-custom');
    await enter(hana, 'agreement-add');
    const dates = hana.locator('[id="pr-lessons.0.date"]');
    await dates.press('Enter');
    const day = hana.locator('[id="date-lessons.0.date-day"]');
    const original = await day.inputValue();
    await day.fill('32');
    await hana.locator('[id="date-lessons.0.date-error"]').waitFor();
    await day.fill(original);
    await inspect(hana, 'month-editor');
    await dates.press('Enter');
    await field(hana, 'lessons.0.allocation').fill('300');
    await field(hana, 'lessons.1.allocation').fill('499.99');
    await item(hana, 'agreement-error').waitFor();
    assert.equal(await item(hana, 'agreement-preview').isEnabled(), false);
    await field(hana, 'lessons.1.allocation').fill('500');
    await hana.locator('[name=grouping][value=separate]').press('Space');
    await price(hana, 80000, 6400, 73600);
    await enter(hana, 'agreement-preview');
    await inspect(hana, 'monthly');
    await enter(hana, 'agreement-submit');
    await item(hana, 'agreement-editor').waitFor({ state: 'detached' });
    await price(hana, 80000, 6400, 73600);
}
