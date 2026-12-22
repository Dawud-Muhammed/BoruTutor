import assert from 'node:assert/strict';
import { changeDecision } from './discovery-revoke.mjs';
import { race, replay } from './competing-selection.mjs';
import { publishMath } from './request-editor.mjs';
import { copy } from './language.mjs';

const item = (p, key) => p.locator('[data-test="' + key + '"]');
const enter = (p, key) => item(p, key).press('Enter');
const card = (p, name) => item(p, 'proposal').filter({ hasText: name });
const field = (p, name) => p.locator('[name="' + name + '"]');
const desk = (id) => '/requests/' + id + '/proposals';
const note = 'Would you teach using diagrams?';
const first = 'We can draw a graph and check each root.';
const second = 'We can factor each equation together.';
const disabled = process.env.AI_ASSISTANT_ENABLED === 'false';
const moveTo = (locator) =>
    locator.evaluate((el) =>
        el.scrollIntoView({ block: 'start', behavior: 'instant' }),
    );

async function submit(page, key, expected = 200) {
    const [response] = await Promise.all([
        page.waitForResponse(
            (r) =>
                r.url().endsWith('/offers') && r.request().method() === 'POST',
        ),
        enter(page, key),
    ]);
    assert.equal(response.status(), expected, key);
    if (expected === 200)
        await page
            .locator('main [role=status]')
            .filter({ hasText: copy.en.verification.vSaved })
            .waitFor();
    if (expected === 409) await item(page, 'offer-conflict').waitFor();
    return response;
}
async function write(page) {
    if (disabled) {
        assert.equal(await item(page, 'writing-proposal').count(), 0);
        return;
    }
    await enter(page, 'writing-proposal');
    const [request] = await Promise.all([
        page.waitForRequest('**/profile/writing'),
        enter(page, 'writing-request-proposal'),
    ]);
    const body = request.postDataJSON();
    assert.equal(body.field, 'proposal');
    assert.equal(body.selection, first);
    assert.deepEqual(Object.keys(body).sort(), [
        'consent',
        'field',
        'locale',
        'requestId',
        'selection',
    ]);
    await item(page, 'writing-apply-proposal').waitFor();
    await page
        .getByRole('dialog')
        .locator('textarea')
        .last()
        .fill(first + ' Then we can try another example.');
    await enter(page, 'writing-apply-proposal');
    assert.match(await field(page, 'message').inputValue(), /another example/);
}

async function offer(
    page,
    trigger,
    price,
    message,
    unit = 'hour',
    assist = false,
) {
    await trigger.press('Enter');
    await field(page, 'unit').selectOption(unit);
    await field(page, 'length').selectOption('90');
    if (unit !== 'session') {
        assert.equal(await field(page, 'frequency').inputValue(), '1');
        assert.equal(await field(page, 'sessions').inputValue(), '1');
    }
    if (assist) {
        await enter(page, 'offer-times');
        assert.equal(
            await field(page, 'schedule').inputValue(),
            copy.en.offers.ofMatch,
        );
    }
    for (const [name, value] of Object.entries({
        amount: price,
        message,
        ...(assist ? {} : { schedule: 'Wednesday at four in the afternoon' }),
        approach: 'A worked example, independent practice and feedback.',
    })) {
        const input = field(page, name);
        if (await input.isEditable()) await input.fill(value);
        else assert.equal(await input.inputValue(), value);
    }
    if (assist) await write(page);
    await enter(page, 'offer-preview');
    await item(page, 'offer-send').waitFor();
    const response = await submit(page, 'offer-send');
    const submitted = response.request().postDataJSON();
    assert.equal(submitted.minutes, 90);
    assert.equal(submitted.frequency, 1);
    assert.equal(submitted.sessions, 1);
    return response;
}

async function profile(customer) {
    await customer.goto('/tutors?q=Selam');
    const tutor = item(customer, 'find-card').filter({
        hasText: 'Selam Example',
    });
    await enter(tutor, 'find-profile');
    await item(customer, 'hire-tutor').waitFor();
}

async function invite({ customer, selam, other, id, check }) {
    await profile(customer);
    await enter(customer, 'invite-tutor');
    const target = item(customer, 'rq-invite-' + id);
    const path = await target.getAttribute('href');
    await target.press('Enter');
    await field(customer, 'note').fill(note);
    await enter(customer, 'invite-preview');
    await customer
        .getByRole('dialog')
        .getByText(note, { exact: true })
        .waitFor();
    await check(customer);
    await submit(customer, 'invite-send');
    assert.equal(
        (
            await other.request.get(path, {
                headers: { Accept: 'application/json' },
            })
        ).status(),
        404,
    );
    await other.goto(desk(id));
    await item(other, 'propose').waitFor();
    assert.equal(await item(other, 'invitation').count(), 0);
    assert.ok(!(await other.locator('main').innerText()).includes(note));
    await selam.goto('/find-work/' + id);
    await enter(selam, 'work-send');
    await item(selam, 'invitation').getByText(note, { exact: true }).waitFor();
    await submit(selam, 'invite-accept');
    console.log('Private invitation accepted, cross-tutor access refused');
}

async function compare(customer, id, check, capture) {
    await customer.goto(desk(id));
    await item(customer, 'proposal-compare').nth(1).waitFor();
    for (const box of await item(customer, 'proposal-compare').all())
        await box.press('Space');
    await enter(customer, 'compare-offers');
    await customer
        .getByRole('heading', { name: copy.en.offers.ofCompare, exact: true })
        .waitFor();
    const cards = item(customer, 'proposal');
    assert.equal(await cards.count(), 2);
    await moveTo(cards.first());
    await check(customer);
    await capture(customer, 'comparison');
}

async function negotiate(args) {
    const { customer, selam, other, id, check, capture } = args;
    await invite(args);
    const initial = await offer(
        selam,
        item(selam, 'propose'),
        '425',
        first,
        'hour',
        true,
    );
    assert.equal(await replay(selam, initial), 409);
    await offer(selam, item(selam, 'revise'), '410', first);
    await item(selam, 'offer-history').locator('summary').press('Enter');
    assert.equal(await item(selam, 'offer-revision').count(), 2);
    await offer(other, item(other, 'propose'), '550', second, 'session');
    await compare(customer, id, check, capture);
    await offer(
        customer,
        item(card(customer, 'Selam Example'), 'counter'),
        '380',
        'Can we adjust the hourly rate?',
    );
    await selam.reload();
    await offer(selam, item(selam, 'revise'), '400', first);
    await item(selam, 'offer-history').locator('summary').press('Enter');
    assert.equal(await item(selam, 'offer-revision').count(), 4);
    await moveTo(item(selam, 'offer-history'));
    await capture(selam, 'history');
    await check(selam);
    for (const [p, privateMessage] of [
        [selam, second],
        [other, first],
    ]) {
        const [read] = await Promise.all([
            p.waitForResponse('**/offers/read'),
            p.reload(),
        ]);
        assert.ok(read.ok());
        const body = await read.json();
        assert.equal(body.items.length, 1);
        assert.ok(!JSON.stringify(body).includes(privateMessage));
        assert.ok(!('shortlisted' in body.items[0]));
    }
    await compare(customer, id, check, capture);
    const proposal = card(customer, 'Selam Example');
    await enter(proposal, 'hire');
    await offer(
        selam,
        item(selam, 'revise'),
        '400',
        first + ' We will check progress.',
    );
    await submit(customer, 'hire-confirm', 409);
    await proposal
        .getByText(/We will check progress/)
        .first()
        .waitFor();
    assert.equal(await item(customer, 'hire-outcome').count(), 0);
    await enter(proposal, 'shortlist');
    await item(proposal, 'unlist').waitFor();
    await compare(customer, id, check, capture);
    assert.match(await proposal.innerText(), /600/);
    assert.match(await card(customer, 'Tigist Assefa').innerText(), /550/);
    console.log(
        'Application, replay, revision, private comparison, counteroffer, response, stale confirmation and shortlist passed',
    );
    await race(args);
}

async function direct({ customer, selam, other, session, check }) {
    await profile(customer);
    await enter(customer, 'hire-tutor');
    const id = await publishMath(customer, 'Private mathematics practice');
    const guest = await session('guest');
    assert.equal(
        (
            await guest.request.get('/find-work/' + id, {
                headers: { Accept: 'application/json' },
            })
        ).status(),
        404,
    );
    assert.equal(
        (
            await other.request.get(desk(id), {
                headers: { Accept: 'application/json' },
            })
        ).status(),
        404,
    );
    await selam.goto(desk(id));
    await submit(selam, 'invite-accept');
    await offer(selam, item(selam, 'propose'), '400', first);
    await customer.goto(desk(id));
    await enter(customer, 'hire');
    await check(customer);
    await submit(customer, 'hire-confirm');
    await item(customer, 'hire-outcome')
        .getByText(copy.en.offers.ofPending, { exact: true })
        .waitFor();
    console.log(
        'Private profile selection needs the intended tutor and ends at agreement pending',
    );
}

async function revoke(session) {
    const sami = await session('sami');
    await sami.goto('/find-work');
    const physics = item(sami, 'work-card').filter({
        hasText: 'Our study group needs help with mechanics.',
    });
    const url = await item(physics, 'work-detail').getAttribute('href');
    await sami.goto(desk(url.split('/').pop()));
    await enter(card(sami, 'Hewan Tadesse'), 'hire');
    await changeDecision(await session('tutor-reviewer'));
    await submit(sami, 'hire-confirm', 409);
    await item(sami, 'proposal')
        .filter({ hasText: copy.en.offers.ofUnavailable })
        .first()
        .waitFor();
    assert.equal(await item(sami, 'hire-outcome').count(), 0);
    console.log('Professional revocation invalidates open selection');
}

export async function negotiations(options) {
    const { session, id } = options;
    const args = {
        ...options,
        customer: await session('hana'),
        selam: await session('hybrid'),
        other: await session('math-01'),
    };
    await negotiate(args);
    await direct(args);
    await revoke(session);
    const guest = await session('guest');
    assert.equal(
        (
            await guest.request.get('/find-work/' + id, {
                headers: { Accept: 'application/json' },
            })
        ).status(),
        404,
    );
}
