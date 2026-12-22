import assert from 'node:assert/strict';
import { enter, item } from './agreement-stale.mjs';
import { tabTo } from './semantics.mjs';

export async function moves({
    hana,
    tutor,
    ruth,
    booking,
    detail,
    inspect,
    review,
    reserve,
    decision,
    counts,
}) {
    const id = booking('Tuesday algebra');
    const initial = await detail(tutor, id);
    const original = initial.sessions[0].startsAt;
    const proposed = new Date(original);
    proposed.setUTCDate(proposed.getUTCDate() + 1);
    const wed = proposed.toISOString().slice(0, 10);
    const [year, month, day] = wed.split('-').map(Number);
    assert.equal(proposed.getUTCDay(), 3);
    async function propose(time) {
        await enter(tutor, 'booking-propose-0');
        const yearInput = tutor.locator('#booking-date-0-year');
        if (Number(await yearInput.inputValue()) === year) {
            await tutor
                .locator('#booking-date-0-month')
                .selectOption(String(month));
            await tutor.locator('#booking-date-0-day').fill(String(day));
        } else {
            // The other calendar still describes tomorrow.
            await tutor.locator('#booking-date-0-day').press('ArrowUp');
        }
        const clock = tutor.locator('input[name=time]');
        await clock.fill(time);
        await tabTo(tutor, item(tutor, 'booking-submit-change'));
        await decision(tutor, 'submit-change');
        await item(tutor, 'booking-withdraw').waitFor();
    }
    await review(ruth, 'Wednesday algebra');
    await propose('14:00');
    const pending = await detail(hana, id);
    assert.equal(pending.sessions[0].startsAt, original);
    assert.equal(pending.changes[0].proposedStart.slice(0, 16), wed + 'T11:00');
    await item(hana, 'booking-comparison').scrollIntoViewIfNeeded();
    await inspect(hana, 'comparison');
    const winner = await reserve(ruth);
    assert.equal(counts('Wednesday algebra').claims, 2);
    await decision(hana, 'accept', 422);
    await item(hana, 'booking-conflict').waitFor();
    await item(hana, 'booking-details').waitFor();
    await inspect(hana, 'conflict');
    for (const page of [hana, tutor]) {
        const result = await detail(page, id);
        assert.equal(result.changes[0].status, 'conflict');
        assert.equal(result.sessions[0].startsAt, original);
        assert.equal(result.sessions[0].endsAt, initial.sessions[0].endsAt);
        assert.equal(result.status, initial.status);
        assert.equal(result.total, initial.total);
        assert.equal(result.expiresAt, initial.expiresAt);
        assert.ok(!JSON.stringify(result).includes(winner));
    }
    assert.equal(counts('Tuesday algebra').claims, 2);
    assert.equal(
        (await detail(ruth, winner)).sessions[0].startsAt.slice(0, 16),
        wed + 'T11:00',
    );
    console.log(
        'K: Wednesday taken, original Tuesday and both sets of claims preserved',
    );
    await propose('13:00');
    await detail(hana, id);
    await decision(hana, 'decline');
    assert.equal((await detail(tutor, id)).sessions[0].startsAt, original);
    await propose('13:00');
    await detail(hana, id);
    await decision(tutor, 'withdraw');
    await decision(hana, 'accept', 422);
    await item(hana, 'booking-error').waitFor();
    await detail(tutor, id);
    await propose('13:00');
    await detail(hana, id);
    await decision(hana, 'accept');
    for (const page of [hana, tutor]) {
        const moved = await detail(page, id);
        assert.equal(moved.sessions[0].startsAt.slice(0, 16), wed + 'T10:00');
        assert.deepEqual(
            moved.changes.map((c) => c.status),
            ['accepted', 'withdrawn', 'declined', 'conflict'],
        );
        assert.equal(moved.total, initial.total);
        assert.equal(moved.expiresAt, initial.expiresAt);
        await page.goto('/dashboard');
        assert.ok(await page.locator('a[href="/bookings"]').count());
    }
    console.log(
        'J, L: decline, withdrawal, stale tab and bilateral move with unchanged price and deadline',
    );
}
