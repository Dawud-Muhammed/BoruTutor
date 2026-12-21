import assert from 'node:assert/strict';
import { copy } from './language.mjs';

const card = (page, id) =>
    page.locator('[data-test="observation-card"][data-revision="' + id + '"]');
const state = async (page, id, expected) => {
    const item = card(page, id);
    await page
        .locator('[data-revision="' + id + '"][data-state="' + expected + '"]')
        .waitFor();
    await item.evaluate((el) =>
        el.scrollIntoView({ block: 'center', behavior: 'instant' }),
    );
    return item;
};

export async function observation({ session, check, capture, narrow }) {
    const guardian = await session('guardian', '/family');
    const learner = await session('hana', '/family');
    const tutor = await session('hybrid', '/notifications');
    const hostNotice = tutor
        .locator('[data-test="notification-open"]')
        .filter({ hasText: copy.en.participation.inboxObservationHost });
    async function awaitHostNotice(count) {
        for (let retry = 0; retry < 30; retry++) {
            await tutor.goto('/notifications');
            await tutor.locator('main h1').first().waitFor();
            if ((await hostNotice.count()) >= count) return;
            await new Promise((resolve) => setTimeout(resolve, 500));
        }
        assert.fail('The test queue did not deliver the expected host notice.');
    }
    await awaitHostNotice(1);
    const before = await hostNotice.count();
    const relationship = learner
        .locator('[data-test^="family-link-"]')
        .filter({ hasText: 'Almaz Example' });
    await relationship
        .getByText(copy.en.family.familyAccepted, { exact: true })
        .waitFor();
    await relationship.evaluate((el) =>
        el.scrollIntoView({ block: 'center', behavior: 'instant' }),
    );
    await capture(learner, 'linked');
    await guardian.goto('/observation');
    const individual = guardian
        .locator('[data-test="observation-card"]')
        .filter({ hasText: copy.en.observation.observationIndividual });
    const target = individual
        .and(guardian.locator('[data-state="available"]'))
        .first();
    const id = await target.getAttribute('data-revision');
    const other = await individual
        .and(guardian.locator('[data-state="approved"]'))
        .first()
        .getAttribute('data-revision');
    assert.ok(id && other && id !== other);

    async function decide(page, action, from, to, scene) {
        const item = await state(page, id, from);
        const trigger = item.locator(
            '[data-test="observation-' + action + '"]',
        );
        await trigger.focus();
        await capture(page, scene, async () => {
            await trigger.press('Enter');
            const confirm = page.locator('[data-test="observation-confirm"]');
            await confirm.waitFor();
            await check(page);
            await confirm.press('Enter');
            await confirm.waitFor({ state: 'detached' });
            await state(page, id, to);
        });
        await check(page);
    }
    await decide(guardian, 'request', 'available', 'pending', 'request');
    await learner.goto('/observation');
    await decide(learner, 'accept', 'pending', 'pending', 'allow');
    await card(learner, id)
        .getByText(copy.en.observation.observationAccepted, { exact: true })
        .waitFor();
    await guardian.reload();
    await state(guardian, id, 'pending');
    await tutor.goto('/observation');
    await decide(tutor, 'accept', 'pending', 'approved', 'tutor');
    await guardian.reload();
    await state(guardian, id, 'approved');
    await capture(guardian, 'approved');
    await learner.reload();
    // Exercise a slower mobile connection during the sensitive write.
    const network = narrow
        ? await learner.context().newCDPSession(learner)
        : null;
    try {
        await network?.send('Network.emulateNetworkConditions', {
            offline: false,
            latency: 250,
            downloadThroughput: 128 * 1024,
            uploadThroughput: 64 * 1024,
        });
        await decide(learner, 'withdraw', 'approved', 'withdrawn', 'withdraw');
    } finally {
        await network?.detach();
    }
    await guardian.reload();
    await state(guardian, id, 'withdrawn');
    await capture(guardian, 'blocked');
    await state(guardian, other, 'approved');
    await learner.reload();
    await state(learner, id, 'withdrawn');
    await card(learner, id)
        .locator('[data-test="observation-retained"]')
        .waitFor();
    await capture(learner, 'retained');

    await awaitHostNotice(before + 1);
    assert.equal(await hostNotice.count(), before + 1);
    if (narrow) await hostNotice.first().tap();
    else await hostNotice.first().press('Enter');
    await tutor.waitForURL('**/observation');
    await state(tutor, id, 'withdrawn');
    await card(tutor, id)
        .getByText(copy.en.observation.observationHost, { exact: true })
        .waitFor();
    await capture(tutor, 'host');
    console.log(
        'Observer blocked, learner retained, one additional host notice, independent arrangement unchanged',
    );
}
