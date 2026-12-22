import assert from 'node:assert/strict';
import { copy, languages, selectLanguage } from './language.mjs';
import { checkReflow } from './layout.mjs';
import { checkTree } from './semantics.mjs';
import { checkContrast } from './contrast.mjs';

const item = (page, name) => page.locator('[data-test="' + name + '"]');
const field = (page, name) => page.locator('[name="' + name + '"]');
const next = (page) => item(page, 'rq-next').press('Enter');
const confidential = 'Only the author can see my reminder.';

async function inspect(page, capture, name) {
    await page.evaluate(() => window.scrollTo(0, 0));
    await checkTree(page, 'en', name);
    await checkReflow(page, 'en', name);
    await checkContrast(page, name);
    await capture(page, name);
}

async function confirm(page, delegate = false) {
    const published = page.waitForResponse(
        (r) =>
            r.request().method() === 'POST' &&
            new URL(r.url()).pathname.endsWith('/transition'),
    );
    await item(page, 'rq-publish').press('Enter');
    const response = await published;
    assert.equal(response.status(), 200);
    const result = await response.json();
    assert.equal(result.status, 'open');
    if (delegate) await item(page, 'rq-create').waitFor();
    else await item(page, 'rq-offers').waitFor();
    assert.equal(
        new URL(page.url()).pathname,
        delegate ? '/requests' : '/requests/' + result.id,
    );
    return result.id;
}

async function fillMath(page, title) {
    await field(page, 'subject').selectOption('subjectMath');
    await field(page, 'grade').selectOption('gradeTen');
    await next(page);
    await field(page, 'title').fill(title);
    await field(page, 'language').selectOption('teachAmharic');
    await field(page, 'format').selectOption('formatOnline');
    await field(page, 'objective').fill(
        'Factor and solve quadratic equations independently.',
    );
    await field(page, 'brief').fill(
        'I need help practising quadratic equations.',
    );
}

async function alternatives(page, capture) {
    const monday = page.locator('[name=days][value=prMonday]');
    const wednesday = page.locator('[name=days][value=prWednesday]');
    const availability = item(page, 'availability');
    const intent = item(page, 'lesson-intent');
    await monday.uncheck();
    await monday.press('Space');
    await wednesday.press('Space');
    const same = /Monday or Wednesday\s+16:00–18:00/;
    assert.match(await availability.innerText(), same);
    assert.match(await intent.innerText(), /One lesson/);
    assert.equal(await field(page, 'frequency').inputValue(), '1');
    assert.equal(await field(page, 'sessions').inputValue(), '1');
    if (!capture) return;

    await inspect(page, capture, 'request-alternatives');
    await item(page, 'lesson-counts').press('Enter');
    const sessions = field(page, 'sessions');
    await sessions.fill('');
    await sessions.pressSequentially('12');
    assert.equal(await sessions.inputValue(), '12');
    assert.equal(
        await sessions.evaluate((el) => el === document.activeElement),
        true,
    );
    await sessions.fill('1');
    await item(page, 'lesson-counts').press('Enter');
    await field(page, 'length').selectOption('custom');
    await field(page, 'minutes').selectOption('30');
    assert.match(await intent.innerText(), /1 hour 30 minutes/);
    await field(page, 'length').selectOption('60');
    await field(page, 'separate').press('Space');
    await field(page, 'start-3').fill('17:30');
    await next(page);
    await item(page, 'rq-errors')
        .getByText(copy.en.requests.rqInterval, { exact: false })
        .waitFor();
    await field(page, 'start-3').fill('17:00');
    assert.match(await availability.innerText(), /Wednesday\s+17:00–18:00/);
    await field(page, 'flexible').press('Space');
    assert.equal(await availability.innerText(), copy.en.requests.rqFlexible);
    await field(page, 'flexible').press('Space');
    assert.equal(await field(page, 'start-3').inputValue(), '17:00');
    await field(page, 'separate').press('Space');

    const date = item(page, 'start-choice');
    const original = await date.innerText();
    await date.press('Enter');
    await field(page, 'calendar').selectOption('ethiopian');
    assert.notEqual(await date.innerText(), original);
    await field(page, 'calendar').selectOption('gregorian');
    assert.equal(await date.innerText(), original);
    await date.press('Enter');
    await selectLanguage(page, 'am', { keyboard: true });
    assert.ok((await availability.innerText()).includes(copy.am.requests.rqOr));
    assert.ok((await intent.innerText()).includes(copy.am.requests.rqLesson));
    await checkReflow(page, 'am', 'request availability');
    await checkTree(page, 'am', 'request availability');
    await item(page, 'preferred-summary').evaluate((el) =>
        el.scrollIntoView({ block: 'center', behavior: 'instant' }),
    );
    await capture(page, 'request-availability-am');
    await selectLanguage(page, 'en', { keyboard: true });
    assert.match(await availability.innerText(), same);
    assert.match(await intent.innerText(), /One lesson/);
}

async function budget(page, amount, capture) {
    await next(page);
    await field(page, 'amount').fill(amount);
    assert.equal(await field(page, 'unit').inputValue(), 'hour');
    await alternatives(page, capture);
    await next(page);
    await item(page, 'rq-preview').waitFor();
    assert.equal(await item(page, 'rq-publish').isDisabled(), true);
    await item(page, 'rq-confirm').check();
}

// Used by the same hiring scenario for both direct and public requests.
export async function publishMath(page, title) {
    await fillMath(page, title);
    await budget(page, '400.00');
    return confirm(page);
}

async function writing(page) {
    await item(page, 'request-support').press('Enter');
    await field(page, 'private_support').fill(confidential);
    const trigger = item(page, 'writing-request');
    if (process.env.AI_ASSISTANT_ENABLED === 'false') {
        assert.equal(await trigger.count(), 0);
        return;
    }
    assert.equal(process.env.AI_FAKE, 'true');
    await trigger.press('Enter');
    const request = page.waitForRequest('**/profile/writing');
    await item(page, 'writing-request-request').press('Enter');
    const body = (await request).postDataJSON();
    assert.equal(body.field, 'request');
    assert.equal(body.selection, await field(page, 'brief').inputValue());
    assert.ok(!JSON.stringify(body).includes(confidential));
    await item(page, 'writing-apply-request').waitFor();
    const chosen =
        'I would like step-by-step practice with quadratic equations.';
    await page.getByRole('dialog').locator('textarea').last().fill(chosen);
    await item(page, 'writing-apply-request').press('Enter');
    assert.equal(await field(page, 'brief').inputValue(), chosen);
}

async function student(page, capture) {
    const title = 'Grade 10 mathematics practice';
    await page.goto('/requests/create');
    await fillMath(page, title);
    await field(page, 'brief').fill('');
    await next(page);
    await item(page, 'rq-errors').waitFor();
    for (const locale of [...Object.keys(languages).slice(1), 'en']) {
        await selectLanguage(page, locale, { keyboard: true });
        assert.equal(await field(page, 'title').inputValue(), title);
        assert.ok(
            (await item(page, 'rq-errors').innerText()).includes(
                copy[locale].requests.rqInvalid,
            ),
        );
    }
    await field(page, 'brief').fill('i need help with quadratic equations');
    await writing(page);
    await inspect(page, capture, 'request-needs');
    await budget(page, '400.00', capture);
    assert.ok(
        !(await item(page, 'rq-preview').innerText()).includes(confidential),
    );
    await inspect(page, capture, 'request-preview');

    // Lose a successful first response. Retrying must return that same draft.
    let original;
    await page.route(
        '**/requests',
        async (route) => {
            const { terms } = route.request().postDataJSON();
            assert.deepEqual(terms.days, [1, 3]);
            assert.equal(terms.frequency, 1);
            assert.equal(terms.sessions, 1);
            assert.equal(terms.duration, 60);
            assert.ok(!('lessons' in terms));
            const response = await route.fetch();
            assert.equal(response.status(), 200);
            original = await response.json();
            await route.abort('failed');
        },
        { times: 1 },
    );
    await item(page, 'rq-publish').press('Enter');
    await item(page, 'rq-errors')
        .filter({ hasText: copy.en.common.offline })
        .waitFor();
    assert.ok((await item(page, 'rq-preview').innerText()).includes(title));
    const id = await confirm(page);
    assert.equal(id, original.id);
    assert.match(
        await item(page, 'availability').innerText(),
        /Monday or Wednesday/,
    );
    console.log(
        'Monday or Wednesday availability published with one requested lesson and no binding dates.',
    );
    return id;
}

async function guardian(page, capture) {
    await page.goto('/requests/create');
    await field(page, 'kind').selectOption('family');
    const roster = await page.locator('#rq-panel').locator('..').innerText();
    for (const text of [
        'Hana',
        'Liya',
        'Abel',
        copy.en.support.gradeNine,
        copy.en.support.gradeEleven,
    ])
        assert.ok(roster.includes(text));
    assert.doesNotMatch(roster, /Ruth|Kebede/);
    await inspect(page, capture, 'request-family');
    await next(page);
    await field(page, 'title').fill('Mixed-grade review');
    await field(page, 'brief').fill(
        'We need mathematics, physics and English tutoring.',
    );
    await field(page, 'objective').fill('Prepare for different term exams.');
    await next(page);
    await field(page, 'amount').fill('300');
    await field(page, 'per_person').selectOption('each');
    await next(page);
    const preview = await item(page, 'rq-preview').innerText();
    assert.match(preview, /300.*3.*900/);
    assert.doesNotMatch(preview, /Hana|Liya|Abel|Almaz/);
    await item(page, 'rq-confirm').check();
    const creation = page.waitForRequest(
        (r) =>
            r.method() === 'POST' && new URL(r.url()).pathname === '/requests',
    );
    const id = await confirm(page, true);
    const request = await creation;
    const { terms } = request.postDataJSON();
    const response = await page.evaluate(
        async ({ terms, scope }) => {
            const xsrf = document.cookie
                .split('; ')
                .find((c) => c.startsWith('XSRF-TOKEN='))
                .slice('XSRF-TOKEN='.length);
            const result = await fetch('/requests', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(xsrf),
                    'X-Profile-Scope': scope,
                },
                body: JSON.stringify({
                    terms: {
                        ...terms,
                        operation_id: crypto.randomUUID(),
                        kind: 'linked',
                        source: 999999999,
                        source_version: null,
                        grade: 'gradeNine',
                        subject: 'subjectMath',
                        per_person: false,
                    },
                }),
            });
            return result.status;
        },
        { terms, scope: request.headers()['x-profile-scope'] },
    );
    assert.equal(response, 403);
    return id;
}

async function study(page, capture) {
    await page.goto('/requests/create');
    await field(page, 'kind').selectOption('group');
    assert.match(await field(page, 'source').innerText(), /physics/i);
    const roster = await page.locator('#rq-panel').locator('..').innerText();
    assert.doesNotMatch(roster, /Ruth|Kebede/);
    await next(page);
    await field(page, 'title').fill('Group physics practice');
    await field(page, 'brief').fill(
        'We would like practice solving mechanics problems together.',
    );
    await field(page, 'objective').fill(
        'Apply the laws of motion to everyday situations.',
    );
    await field(page, 'format').selectOption('formatInPerson');
    await field(page, 'area').selectOption('areaBahirDar');
    await item(page, 'request-support').press('Enter');
    await page.locator('[name=support][value=supportText]').check();
    await next(page);
    await field(page, 'amount').fill('800');
    await inspect(page, capture, 'request-schedule');
    await next(page);
    await item(page, 'rq-confirm').check();
    return confirm(page);
}

export async function requestEditor(session, capture) {
    const hana = await session('hana');
    const math = await student(hana, capture);
    const family = await guardian(await session('guardian'), capture);
    const group = await study(await session('sami'), capture);
    const guest = await session('guest');
    for (const id of [math, family, group]) {
        const response = await guest.goto('/find-work/' + id);
        assert.equal(response.status(), 200);
        const text = await guest.locator('main').innerText();
        assert.doesNotMatch(
            text,
            /Almaz Example|Hana Sample|Liya Example|Abel Sample|Sami Example|Lake Tana/,
        );
        assert.ok(!text.includes(confidential));
    }
    const unauthorized = await hana.request.get('/requests/' + group, {
        headers: { Accept: 'application/json' },
    });
    assert.equal(unauthorized.status(), 404);
    return { math, family, group };
}
