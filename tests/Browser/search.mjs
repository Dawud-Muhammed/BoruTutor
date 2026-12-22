import assert from 'node:assert/strict';
import { copy, languages, selectLanguage } from './language.mjs';

const field = (page, name) => page.locator('[data-test="find-' + name + '"]');
const enter = (page, name) => field(page, name).press('Enter');
const count = async (page) =>
    Number(
        (
            await field(page, 'results').locator('.find-count').innerText()
        ).replace(/[^0-9]/g, ''),
    );

async function submit(page, button, expected = 200) {
    const [response] = await Promise.all([
        page.waitForResponse(
            (r) =>
                new URL(r.url()).pathname === '/tutors/search' &&
                r.request().method() === 'POST',
        ),
        enter(page, button),
    ]);
    assert.equal(response.status(), expected);
    const body = await response.json();
    if (expected === 200) {
        await page.waitForFunction(
            (total) =>
                Number(
                    document
                        .querySelector('#find-results .find-count')
                        ?.innerText.replace(/[^0-9]/g, ''),
                ) === total,
            body.total,
        );
        await field(page, 'search').waitFor();
        await page.locator('[data-test="find-search"]:enabled').waitFor();
        assert.equal(await field(page, 'card').count(), body.tutors.length);
    } else {
        await field(page, 'error').waitFor();
    }
    return body;
}

async function openFilters(page, narrow) {
    if (narrow) await enter(page, 'filters');
    await field(page, 'grade').waitFor();
}

async function online(page, narrow, check) {
    await field(page, 'q').fill('Math');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    assert.equal(
        await field(page, 'q').inputValue(),
        copy.en.support.subjectMath,
    );
    await openFilters(page, narrow);
    if (narrow)
        await page
            .getByText(copy.en.discovery.findMapError, { exact: true })
            .waitFor();
    await field(page, 'format-formatOnline').press('Space');
    await field(page, 'grade').selectOption('gradeTen');
    await field(page, 'language').selectOption('teachAmharic');
    await field(page, 'unit').selectOption('hour');
    await field(page, 'max').fill('450');
    await check(page);
    const online = await submit(page, 'apply');
    assert.ok(online.total > 0);
    for (const tutor of online.tutors) {
        assert.ok(tutor.format.includes('formatOnline'));
        assert.ok(tutor.teaching_language.includes('teachAmharic'));
        assert.ok(
            tutor.pairs.some(
                ({ subject, grade }) =>
                    subject === 'subjectMath' && grade === 'gradeTen',
            ),
        );
        assert.equal(tutor.unit, 'hour');
        assert.ok(Number(tutor.rate) <= 450);
        assert.equal(tutor.distance, null);
    }
    await page.waitForURL((url) => url.searchParams.get('max') === '450');
    await field(page, 'sort').selectOption('low');
    await page.waitForURL((url) => url.searchParams.get('sort') === 'low');
    const url = page.url();
    await check(page);
    const chosen = field(page, 'profile').last();
    await chosen.evaluate((a) => {
        a.scrollIntoView({ block: 'center', behavior: 'instant' });
        a.focus({ preventScroll: true });
    });
    const top = await page.evaluate(() => scrollY);
    const href = await chosen.getAttribute('href');
    await chosen.press('Enter');
    await page.locator('[data-test="public-tutor"]').waitFor();
    await page.goBack();
    await page.waitForURL(url);
    assert.equal(
        await field(page, 'q').inputValue(),
        copy.en.support.subjectMath,
    );
    assert.equal(await count(page), online.total);
    await page.locator('[data-test=find-profile]:focus').waitFor();
    assert.equal(await field(page, 'sort').inputValue(), 'low');
    assert.equal(await chosen.getAttribute('href'), href);
    assert.ok(await chosen.evaluate((a) => a === document.activeElement));
    const returned = await page.evaluate(() => scrollY);
    assert.ok(
        Math.abs(returned - top) < 4,
        'Result scroll position ' + top + ' returned at ' + returned,
    );
}

async function nearby(page, narrow, check) {
    await page.goto('/tutors');
    const context = page.context();
    const origin = new URL(page.url()).origin;
    await context.grantPermissions([], { origin });
    await enter(page, 'locate');
    await enter(page, 'allow');
    await field(page, 'location-error')
        .filter({ hasText: copy.en.discovery.findDenied })
        .waitFor();
    await field(page, 'q').fill('Physics');
    await field(page, 'area').selectOption('areaBahirDar');
    await field(page, 'radius').selectOption('5');
    const local = await submit(page, 'search');
    assert.ok(local.total >= 6);
    for (const tutor of local.tutors) {
        assert.ok(tutor.format.includes('formatInPerson'));
        assert.ok(tutor.distance != null && tutor.distance <= 5);
    }
    await check(page);
    if (!narrow && local.last > 1) {
        const second = await submit(page, 'page-2');
        assert.equal(second.page, 2);
        assert.ok(
            second.tutors.every(
                (t) =>
                    !local.tutors.some(
                        (previous) => t.publicId === previous.publicId,
                    ),
            ),
        );
        await submit(page, 'page-1');
    }
    await openFilters(page, narrow);
    await field(page, 'grade').selectOption('gradeEleven');
    await field(page, 'language').selectOption('teachAmharic');
    await field(page, 'more').locator('summary').press('Enter');
    await field(page, 'support-supportText').press('Space');
    await check(page);
    const accessible = await submit(page, 'apply');
    assert.ok(accessible.total > 0);
    assert.ok(
        accessible.tutors.every((t) => t.accommodation.includes('supportText')),
    );
    assert.ok(!page.url().includes('support'));
    await check(page);
    await context.grantPermissions(['geolocation'], { origin });
    const latitude = 11.5936412,
        longitude = 37.3907781;
    const leaks = [];
    const audit = (request) => {
        if (
            [latitude, longitude].some((n) =>
                (
                    request.url() +
                    (request.postData() ?? '') +
                    JSON.stringify(request.headers())
                ).includes(String(n)),
            )
        )
            leaks.push(request.resourceType());
    };
    page.on('request', audit);
    await context.setGeolocation({ latitude, longitude, accuracy: 80 });
    await enter(page, 'locate');
    await enter(page, 'allow');
    await field(page, 'discard').waitFor();
    const [request, results] = await Promise.all([
        page.waitForRequest(
            (r) => new URL(r.url()).pathname === '/tutors/search',
        ),
        submit(page, 'search'),
    ]);
    const data = request.postDataJSON();
    assert.equal(data.lat, 11.59);
    assert.equal(data.lng, 37.39);
    assert.ok(!data.area);
    const persistent = await page.evaluate(() =>
        JSON.stringify([
            location.href,
            history.state,
            document.documentElement.outerHTML,
            localStorage,
            sessionStorage,
        ]),
    );
    for (const value of [latitude, longitude, data.lat, data.lng]) {
        assert.ok(!persistent.includes(String(value)));
        assert.ok(!JSON.stringify(results).includes(String(value)));
    }
    const [discarded] = await Promise.all([
        page.waitForResponse(
            (r) => new URL(r.url()).pathname === '/tutors/search',
        ),
        enter(page, 'discard'),
    ]);
    const refreshed = discarded.request().postDataJSON();
    assert.ok(!('lat' in refreshed) && !('lng' in refreshed));
    assert.ok(
        (await discarded.json()).tutors.every(
            (tutor) => tutor.distance === null,
        ),
    );
    if (!narrow) {
        await page.clock.install();
        await enter(page, 'locate');
        await enter(page, 'allow');
        await field(page, 'discard').waitFor();
        await submit(page, 'search');
        await page.clock.fastForward(290000);
        assert.ok(await field(page, 'discard').isVisible());
        const expired = page.waitForRequest('**/tutors/search');
        await page.clock.fastForward(11000);
        const reset = (await expired).postDataJSON();
        assert.ok(!('lat' in reset) && !('lng' in reset));
        await field(page, 'location-error')
            .filter({ hasText: copy.en.discovery.findExpired })
            .waitFor();
    }
    page.off('request', audit);
    assert.deepEqual(leaks, []);
    await context.clearPermissions();
    await context.setGeolocation(null);
    await page.goto('/tutors?format=formatOnline');
    assert.ok((await count(page)) > 0);
}

async function recovery(page) {
    await page.goto('/tutors');
    const post = '**/tutors/search';
    const query = field(page, 'q');
    const error = field(page, 'error');
    await query.fill('11.59364, 37.39077');
    await enter(page, 'search');
    await error.filter({ hasText: copy.en.search.dsKeyword }).waitFor();
    assert.equal(new URL(page.url()).search, '');

    // A newer search must win while the previous response is still in flight.
    const pending = Promise.withResolvers();
    await page.route(post, (route) => pending.resolve(route), { times: 1 });
    await query.fill('Physics');
    await enter(page, 'search');
    const old = await pending.promise;
    await query.fill('Mathematics');
    const current = await submit(page, 'search');
    assert.ok(current.total > 0);
    await old.fulfill({ json: { page: 1, last: 1, total: 0, tutors: [] } });
    await page.evaluate(() => new Promise(requestAnimationFrame));
    assert.equal(await count(page), current.total);
    assert.equal(await query.inputValue(), 'Mathematics');
    for (const [status, key] of [
        [429, 'wait'],
        [419, 'expired'],
    ]) {
        const before = await count(page);
        await page.route(post, (route) => route.fulfill({ status, json: {} }), {
            times: 1,
        });
        await query.fill('Physics');
        await enter(page, 'search');
        await error.filter({ hasText: copy.en.common[key] }).waitFor();
        assert.equal(await query.inputValue(), 'Physics');
        assert.equal(await count(page), before);
        if (status === 429) {
            await error.getByRole('button').press('Enter');
            await error.waitFor({ state: 'detached' });
            await page.waitForURL(
                (url) => url.searchParams.get('q') === 'Physics',
            );
        }
    }
}

async function locationErrors(page, capture) {
    await page.goto('/tutors');
    for (const [kind, label] of Object.entries({
        unsupported: 'findUnavailable',
        unavailable: 'findUnavailable',
        timeout: 'findTimeout',
        insecure: 'findSecure',
        expired: 'findExpired',
        imprecise: 'findInexact',
        cancel: null,
    })) {
        await page.evaluate((kind) => {
            Object.defineProperty(window, 'isSecureContext', {
                configurable: true,
                value: kind !== 'insecure',
            });
            Object.defineProperty(navigator, 'geolocation', {
                configurable: true,
                value:
                    kind === 'unsupported'
                        ? undefined
                        : {
                              getCurrentPosition(ok, fail) {
                                  if (kind === 'timeout')
                                      return fail({ code: 3 });
                                  if (kind === 'unavailable')
                                      return fail({ code: 2 });
                                  const deliver = () =>
                                      ok({
                                          coords: {
                                              latitude: 11.59,
                                              longitude: 37.39,
                                              accuracy:
                                                  kind === 'imprecise'
                                                      ? 2500
                                                      : 20,
                                          },
                                          timestamp:
                                              Date.now() -
                                              (kind === 'expired' ? 400000 : 0),
                                      });
                                  if (kind === 'cancel')
                                      window.deliverPosition = deliver;
                                  else deliver();
                              },
                          },
            });
        }, kind);
        await enter(page, 'locate');
        await enter(page, 'allow');
        if (!label) await page.keyboard.press('Escape');
        await field(page, 'allow').waitFor({ state: 'detached' });
        if (!label) {
            await page.evaluate(() => window.deliverPosition());
            await page.evaluate(() => new Promise(requestAnimationFrame));
            assert.equal(await field(page, 'location-error').count(), 0);
        } else {
            await field(page, 'location-error')
                .filter({ hasText: copy.en.discovery[label] })
                .waitFor();
        }
        if (kind === 'imprecise') await capture(page, 'low-accuracy');
        assert.equal(await field(page, 'discard').count(), 0);
        assert.equal(await field(page, 'area').inputValue(), '');
    }
}

async function translated(page, check, capture) {
    await page.goto(
        '/tutors?subject=subjectPhysics&area=areaBahirDar&radius=5&format=formatInPerson',
    );
    await field(page, 'unit').selectOption('hour');
    await field(page, 'min').fill('500');
    await field(page, 'max').fill('300');
    await submit(page, 'apply', 422);
    for (const locale of [...Object.keys(languages).slice(1), 'en']) {
        await selectLanguage(page, locale, { keyboard: true });
        assert.equal(
            await field(page, 'q').inputValue(),
            copy[locale].support.subjectPhysics,
        );
        assert.equal(await field(page, 'max').inputValue(), '300');
        assert.equal(await field(page, 'area').inputValue(), 'areaBahirDar');
        await field(page, 'error')
            .filter({ hasText: copy[locale].search.dsRange })
            .waitFor();
        await check(page);
    }
    await page.goto(
        '/tutors?subject=subjectPhysics&area=areaBahirDar&radius=5&format=formatInPerson',
    );
    await field(page, 'card').first().waitFor();
    assert.equal(await field(page, 'card').count(), 6);
    await capture(page, 'physics');
    await selectLanguage(page, 'am', { keyboard: true });
    await check(page);
    await capture(page, 'amharic');
    await selectLanguage(page, 'en', { keyboard: true });
}

export async function journeys({ page, check, capture, narrow }) {
    await online(page, narrow, check);
    console.log(
        'Mathematics by grade, language, hourly budget and profile return passed',
    );
    await nearby(page, narrow, check);
    console.log(
        'Permission denial, local coverage, support, coarse one-shot origin and nationwide search passed',
    );
    if (!narrow) {
        await recovery(page);
        await locationErrors(page, capture);
        await translated(page, check, capture);
    }
    await page.goto('/tutors');
    await field(page, 'card').first().waitFor();
}
