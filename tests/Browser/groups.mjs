import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { copy, selectLanguage } from './language.mjs';

const field = (scope, name) =>
    scope.locator('[data-test="group-' + name + '"]');
const enter = (scope, name) => field(scope, name).press('Enter');

async function send(leader, number) {
    const before = await field(leader, 'outgoing').count();
    await field(leader, 'mobile').fill(number);
    await enter(leader, 'invite');
    await field(leader, 'outgoing').nth(before).waitFor();
    assert.equal(await field(leader, 'mobile').inputValue(), '');
}

export async function groups({ session, mobile, capture, check, post }) {
    const leader = await session('sami', '/groups');
    const groupName = 'የሒሳብ ጥናት ' + randomUUID().slice(0, 8);
    const original = await leader.locator('html').getAttribute('lang');
    const alternate = original === 'am' ? 'en' : 'am';
    await leader.setViewportSize({ width: 375, height: 812 });
    await field(leader, 'name').fill(groupName);
    await field(leader, 'objective').fill(
        'Solve and compare quadratic equations together.',
    );
    for (const [key, value] of [
        ['subject', 'subjectMath'],
        ['grade', 'gradeNine'],
        ['language', 'teachEnglish'],
        ['format', 'formatInPerson'],
        ['area', 'areaBahirDar'],
        ['accommodation', 'supportCaptions'],
    ])
        await field(leader, key).selectOption(value);
    await selectLanguage(leader, alternate, { keyboard: true });
    assert.equal(await field(leader, 'name').inputValue(), groupName);
    assert.equal(await field(leader, 'area').inputValue(), 'areaBahirDar');
    await enter(leader, 'review');
    await field(leader, 'preview')
        .getByText(groupName, { exact: true })
        .waitFor();
    await check(leader);
    await capture(leader, 'study-group-review');
    await enter(leader, 'create');
    await leader.waitForURL((url) => /^\/groups\/\d+$/.test(url.pathname));
    const path = new URL(leader.url()).pathname;
    await field(leader, 'mobile').fill('123');
    await enter(leader, 'invite');
    const error = leader.locator('#group-mobile-error');
    await error.waitFor();
    assert.equal(await error.innerText(), copy[alternate].mobile.invalid);
    await selectLanguage(leader, original, { keyboard: true });
    assert.equal(await error.innerText(), copy[original].mobile.invalid);
    assert.equal(await field(leader, 'mobile').inputValue(), '123');
    await send(leader, await mobile('basic-approved'));
    await send(leader, await mobile('kebede'));
    assert.equal(await field(leader, 'roster').locator('li').count(), 1);

    const participant = await session('basic-approved', '/groups');
    const incoming = field(participant, 'incoming').filter({
        hasText: groupName,
    });
    await participant.setViewportSize({ width: 320, height: 850 });
    await enter(incoming, 'accept');
    await field(participant, 'confirm').waitFor();
    await check(participant);
    await participant.keyboard.press('Escape');
    await field(participant, 'confirm').waitFor({ state: 'detached' });
    assert.equal(
        await participant.evaluate(() => document.activeElement.dataset.test),
        'group-accept',
    );
    await participant.keyboard.press('Enter');
    await enter(participant, 'confirm');
    await participant.waitForURL((url) => url.pathname === path);
    await field(participant, 'roster')
        .getByText(/Sami Example/)
        .waitFor();

    const other = await session('kebede', '/groups');
    const second = field(other, 'incoming').filter({ hasText: groupName });
    await enter(second, 'decline');
    await enter(other, 'confirm');
    await second.waitFor({ state: 'detached' });
    assert.equal((await other.request.get(path)).status(), 403);

    await leader.reload();
    await field(leader, 'roster')
        .getByText(/Aster Sample/)
        .waitFor();
    assert.equal(await field(leader, 'roster').locator('li').count(), 2);
    assert.doesNotMatch(await field(leader, 'roster').innerText(), /Kebede/);
    await field(leader, 'outgoing')
        .getByText(copy[original].groups.sgDeclined, { exact: true })
        .waitFor();
    await check(leader);
    await capture(leader, 'study-group-workspace');

    assert.equal(await field(participant, 'invite').count(), 0);
    const denied = await post(participant, path + '/invite', {
        mobile: await mobile('kebede'),
    });
    assert.equal(
        typeof denied.status === 'function' ? denied.status() : denied.status,
        403,
    );
    await field(participant, 'category').selectOption('privacy');
    const privateText = 'Please keep my practice notes private.';
    await field(participant, 'description').fill(privateText);
    await enter(participant, 'report');
    await enter(participant, 'confirm');
    await field(participant, 'submitted').waitFor();
    assert.equal(await field(participant, 'description').inputValue(), '');
    await leader.reload();
    await field(leader, 'remove').waitFor();
    assert.ok(!(await leader.content()).includes(privateText));
    assert.equal(await field(leader, 'submitted').count(), 0);
    await enter(leader, 'remove');
    await enter(leader, 'confirm');
    await field(leader, 'remove').waitFor({ state: 'detached' });
    assert.equal(await field(leader, 'roster').locator('li').count(), 1);
    assert.equal((await participant.request.get(path)).status(), 403);

    await send(leader, await mobile('basic-approved'));
    await participant.goto('/groups');
    await enter(incoming, 'accept');
    await enter(participant, 'confirm');
    await participant.waitForURL((url) => url.pathname === path);
    await enter(participant, 'leave');
    await enter(participant, 'confirm');
    await participant.waitForURL((url) => url.pathname === '/groups');
    assert.equal((await participant.request.get(path)).status(), 403);
    await leader.reload();
    await enter(leader, 'archive');
    await enter(leader, 'confirm');
    await leader.waitForURL((url) => url.pathname === '/groups');
    await field(leader, 'open').filter({ hasText: groupName }).press('Enter');
    await field(leader, 'roster').waitFor();
    assert.equal(await field(leader, 'invite').count(), 0);
}
