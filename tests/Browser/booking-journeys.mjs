import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { enter, item } from './agreement-stale.mjs';

const empty = { claims: 0, bookings: 0, sessions: 0, attempts: 0 };
const single = { claims: 2, bookings: 1, sessions: 1, attempts: 1 };

// Keep this tab's authenticated CSRF and account scope. Exercise server
// refusal even when the controls are correctly absent in the page.
async function refused(page, readRequest, data, expected) {
    const headers = readRequest.headers();
    const response = await page.request.post(
        readRequest.url().replace(/\/read$/u, ''),
        {
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': headers['x-xsrf-token'],
                'X-Profile-Scope': headers['x-profile-scope'],
            },
            data,
            maxRedirects: 0,
        },
    );
    assert.equal(response.status(), expected);
}

async function readOnly(page, id, role, detail) {
    const [request, row] = await Promise.all([
        page.waitForRequest('**/bookings/' + id + '/read'),
        detail(page, id),
    ]);
    assert.equal(row.role, role);
    assert.equal(row.canManage, false);
    assert.equal(await item(page, 'booking-cancel').count(), 0);
    assert.equal(await item(page, 'booking-propose-0').count(), 0);
    assert.ok(!('changes' in row) && !('learners' in row));
    await refused(
        page,
        request,
        {
            operation: 'cancel',
            version: row.version,
            reason: 'Unavailable for this lesson.',
            confirmed: true,
        },
        404,
    );
    return row;
}

async function family({
    session,
    detail,
    review,
    reserve,
    booking,
    counts,
    narrow,
    inspect,
}) {
    const guardian = await session('guardian');
    const individual = 'Individual mathematics';
    const payer = await readOnly(
        guardian,
        booking(individual),
        'payer',
        detail,
    );
    assert.equal(payer.total, 60000);
    assert.deepEqual(counts(individual), single);
    const title = 'Family equations';
    await review(guardian, title);
    assert.equal(await item(guardian, 'booking-learner').count(), 2);
    if (narrow) await inspect(guardian, 'family');
    const id = await reserve(guardian);
    const row = await detail(guardian, id);
    assert.equal(row.role, 'customer');
    assert.equal(row.kind, 'family');
    assert.equal(row.total, 40000);
    assert.deepEqual(
        row.learners.flatMap((l) => l.pairs.map((p) => p.grade)).sort(),
        ['gradeEleven', 'gradeTen'],
    );
    assert.deepEqual(counts(title), { ...single, claims: 3 });
    const hana = await session('hana');
    const earlier = await detail(hana, booking('Tuesday algebra'));
    assert.equal(earlier.status, 'reserved');
    assert.equal(earlier.tutor, row.tutor);
    assert.equal(earlier.sessions[0].endsAt, row.sessions[0].startsAt);
    assert.deepEqual(counts('Tuesday algebra'), single);
}

async function group({
    session,
    detail,
    review,
    reserve,
    cancel,
    booking,
    counts,
    inspect,
}) {
    const leader = await session('sami');
    const title = 'Five physics learners';
    const other = 'Simultaneous equations';
    const previous = booking(other);
    await review(leader, title);
    assert.equal(await item(leader, 'booking-learner').count(), 5);
    await reserve(leader, true);
    assert.deepEqual(counts(title), empty);
    assert.deepEqual(counts(other), single);
    assert.equal(booking(other), previous);
    const message = await leader.locator('main').innerText();
    assert.ok(!message.includes(other) && !message.includes(previous));
    const learner = await session('kebede');
    await detail(learner, previous);
    await cancel(learner);
    assert.equal(counts(other).claims, 0);
    await review(leader, title);
    const id = await reserve(leader);
    const row = await detail(leader, id);
    assert.equal(row.learners.length, 5);
    assert.equal(row.kind, 'group');
    assert.equal(row.total, 40000);
    await inspect(leader, 'group');
    const participant = await readOnly(learner, id, 'learner', detail);
    assert.equal('total' in participant, false);
    assert.equal('allocation' in participant.sessions[0], false);
    assert.equal(await item(learner, 'booking-total').count(), 0);
    assert.equal(participant.sessions[0].startsAt, row.sessions[0].startsAt);
    assert.deepEqual(counts(title), { ...single, claims: 6 });
}

async function compete({ session, review, counts }) {
    const titles = ['Race one', 'Race two'];
    const pages = [await session('abel'), await session('ruth')];
    const confirm = await Promise.all(
        pages.map(async (page, i) => {
            const id = await review(page, titles[i]);
            await enter(page, 'booking-reserve');
            await page.getByRole('dialog').waitFor();
            return async () => {
                const [response] = await Promise.all([
                    page.waitForResponse(
                        (r) =>
                            r.request().method() === 'POST' &&
                            r.url().endsWith('/bookings/reserve/' + id),
                    ),
                    enter(page, 'booking-confirm'),
                ]);
                if (response.status() === 200)
                    await item(page, 'booking-details').waitFor();
                else await item(page, 'booking-conflict').waitFor();
                return response.status();
            };
        }),
    );
    const results = await Promise.all(confirm.map((send) => send()));
    assert.deepEqual(
        results.toSorted((a, b) => a - b),
        [200, 422],
    );
    for (const [i, title] of titles.entries()) {
        const won = results[i] === 200;
        assert.deepEqual(counts(title), won ? single : empty);
        assert.ok(
            !(await pages[i].locator('main').innerText()).includes(
                titles[1 - i],
            ),
        );
    }
}

async function conflicts({ session, review, reserve, counts }) {
    for (const [actor, title] of [
        ['liya', 'Graph practice'],
        ['hana', 'Second tutor'],
        ['hybrid', 'Learning algebra'],
    ]) {
        const page = await session(actor);
        await review(page, title);
        await reserve(page, true);
        assert.deepEqual(counts(title), empty);
        assert.deepEqual(counts('Tuesday algebra'), single);
    }
}

async function protection({
    session,
    detail,
    cancel,
    booking,
    review,
    reserve,
    counts,
}) {
    const customer = await session('ruth');
    const funded = booking('Funded example');
    const before = await detail(customer, funded);
    assert.equal(before.status, 'confirmed');
    assert.equal(before.canCancel, false);
    await cancel(customer, 'review');
    const after = await detail(customer, funded);
    assert.equal(after.status, 'review');
    assert.equal(after.total, before.total);
    assert.equal(after.cancellations[0].review, true);
    assert.deepEqual(counts('Funded example'), single);

    const hana = await session('hana');
    const title = 'Revised plan';
    const [request] = await Promise.all([
        hana.waitForRequest('**/bookings/reserve/*/read'),
        review(hana, title),
    ]);
    await refused(
        hana,
        request,
        { revision: 1, units: [0], operationId: randomUUID(), confirmed: true },
        409,
    );
    assert.deepEqual(counts(title), empty);
    const current = await reserve(hana);
    assert.equal((await detail(hana, current)).revision, 2);
    assert.deepEqual(counts(title), single);
}

export async function journeys({ counts, ...helpers }) {
    const context = {
        ...helpers,
        counts: (title) => {
            const { bookings, sessions, attempts, claims } = counts(title);
            return { bookings, sessions, attempts, claims };
        },
    };
    await family(context);
    console.log(
        'C, D, I: payer denied, mixed grades and adjacent appointments protected',
    );
    await group(context);
    console.log('E, F: group rollback, release and six active claims');
    await conflicts(context);
    await compete(context);
    console.log(
        'G, H: competing browser submissions, learner conflicts and cross-role protection',
    );
    await protection(context);
    console.log('P, Q: funded cancellation review and stale agreement refused');
}
