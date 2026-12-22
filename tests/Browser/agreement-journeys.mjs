import assert from 'node:assert/strict';
import { savePreference, setTheme } from './accessibility.mjs';
import { copy, languages, selectLanguage } from './language.mjs';
import { tabTo } from './semantics.mjs';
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
    publish,
    ready,
} from './agreement-stale.mjs';

async function denied(page, url) {
    const [read] = await Promise.all([
        page.waitForRequest((r) => r.url().endsWith('/agreements/read')),
        page.goto('/agreements'),
    ]);
    const headers = read.headers();
    const response = await page.request.post(url + '/accept', {
        data: { operation: 'accept', revision: 1, confirmed: true },
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': headers['x-xsrf-token'],
            'X-Profile-Scope': headers['x-profile-scope'],
        },
        maxRedirects: 0,
    });
    assert.ok(
        [403, 404].includes(response.status()),
        'Other participant denied after recent authentication',
    );
    const screen = await page.request.get(url, { maxRedirects: 0 });
    assert.ok([403, 404].includes(screen.status()));
}

export async function hourly({ hana, tutor, guardian, inspect, accounts }) {
    const url = await find(hana, 'Hourly algebra');
    const source = '/requests/' + url.split('/').at(-1) + '/proposals';
    await hana.goto(source);
    const outcome = item(hana, 'hire-outcome');
    await outcome.locator('a[href="' + url + '"]').press('Enter');
    await ready(hana);
    assert.match(await item(hana, 'agreement-tutor').innerText(), /Selam/);
    assert.match(await item(hana, 'agreement-customer').innerText(), /Hana/);
    assert.match(await item(hana, 'agreement-approver').innerText(), /Hana/);
    assert.match(await item(hana, 'agreement-payer').innerText(), /Almaz/);
    await enter(hana, 'agreement-edit');
    assert.equal(await field(hana, 'unit').inputValue(), 'hour');
    const minute = async (name) => {
        const [hours, minutes] = (
            await field(hana, 'pattern.' + name).inputValue()
        )
            .split(':')
            .map(Number);
        return 60 * hours + minutes;
    };
    assert.equal((await minute('to')) - (await minute('from')), 90);
    assert.equal(await field(hana, 'lessons.0.minutes').count(), 0);
    await field(hana, 'amount').fill('400.001');
    await item(hana, 'agreement-error').waitFor();
    const invalid = await item(hana, 'agreement-error').innerText();
    await inspect(hana, 'hourly-validation');
    assert.equal(await hana.locator('html').getAttribute('lang'), 'en');
    await selectLanguage(hana, 'am', { keyboard: true });
    assert.equal(await field(hana, 'amount').inputValue(), '400.001');
    assert.notEqual(await item(hana, 'agreement-error').innerText(), invalid);
    await selectLanguage(hana, 'en', { keyboard: true });
    await field(hana, 'amount').fill('400.00');
    await price(hana, 60000, 3000, 57000);
    await inspect(hana, 'hourly-editor');
    await enter(hana, 'agreement-draft');
    await item(hana, 'agreement-editor').waitFor({ state: 'detached' });
    await open(tutor, url);
    assert.equal(await item(tutor, 'agreement-price').count(), 0);
    await enter(hana, 'agreement-edit');
    await price(hana, 60000);
    await publish(hana);
    await inspect(hana, 'hourly-guardian');
    await enter(hana, 'agreement-accept');
    await enter(hana, 'agreement-confirm');
    await field(hana, 'password').fill(accounts.hana.password);
    await enter(hana, 'confirm-password-button');
    await ready(hana);
    assert.equal(await accepted(hana, 'customer'), 'false');
    await accept(hana);
    await open(tutor, url);
    await price(tutor, 60000, 3000, 57000);
    await accept(tutor);
    assert.equal(
        await item(tutor, 'agreement').getAttribute('data-status'),
        'accepted',
    );
    await denied(guardian, url);
}

export async function weekly({ hana, tutor, inspect, narrow }) {
    const url = await find(hana, 'B-17');
    await open(hana, url);
    const values = async () => {
        await price(hana, 80000, 4000, 76000);
        assert.deepEqual(
            await item(hana, 'agreement-lesson')
                .locator('[data-santim]')
                .evaluateAll((list) => list.map((el) => el.dataset.santim)),
            ['30000', '50000'],
        );
        assert.equal(
            await item(hana, 'agreement').getAttribute('data-revision'),
            '1',
        );
    };
    await values();
    for (const width of narrow
        ? [320]
        : [320, 375, 390, 430, 768, 1024, 1280, 1536, 1920]) {
        await hana.setViewportSize({ width, height: width < 768 ? 860 : 1024 });
        await inspect(hana, 'b17-' + width);
        const lines = await item(hana, 'fee-total').evaluate((node) => {
            const range = document.createRange();
            range.selectNodeContents(node.querySelector('span'));
            return new Set(
                [...range.getClientRects()].map((rect) => Math.round(rect.top)),
            ).size;
        });
        assert.equal(lines, 1, 'Keep the B-17 payer total on one line');
    }
    if (!narrow) {
        await hana.setViewportSize({ width: 1536, height: 1024 });
        let previous = 'system';
        for (const theme of ['light', 'dark', 'system']) {
            await setTheme(hana, 'en', previous, theme);
            previous = theme;
            await inspect(hana, 'b17-' + theme);
        }
    }
    const instants = () =>
        item(hana, 'agreement-schedule')
            .locator('time')
            .evaluateAll((list) => list.map((el) => el.dateTime));
    const before = await instants();
    for (const locale of [...Object.keys(languages).slice(1), 'en']) {
        await selectLanguage(hana, locale, { keyboard: true });
        await values();
        assert.deepEqual(await instants(), before);
        assert.equal(await item(hana, 'agreement-accept').isVisible(), true);
        await inspect(hana, 'b17-' + locale);
    }
    await hana.locator('main h1').evaluate((el) => {
        el.tabIndex = -1;
        el.focus();
    });
    await tabTo(hana, item(hana, 'agreement-accept'));
    await hana.keyboard.press('Enter');
    await hana.getByRole('dialog').waitFor();
    await inspect(hana, 'b17-confirmation');
    await hana.keyboard.press('Escape');
    await hana.locator('[data-test=agreement-accept]:focus').waitFor();
    await hana.keyboard.press('Enter');
    await confirm(hana);
    await open(tutor, url);
    await inspect(tutor, 'b17-tutor');
    await accept(tutor);
    await open(hana, url);
    await values();
    assert.equal(
        await item(hana, 'agreement').getAttribute('data-status'),
        'accepted',
    );
    const calendar = field(hana.locator('main'), 'calendar');
    const next =
        (await calendar.inputValue()) === 'gregorian'
            ? 'ethiopian'
            : 'gregorian';
    await savePreference(hana, () => calendar.selectOption(next), {
        calendar: next,
    });
    assert.deepEqual(await instants(), before);
    await values();
    await inspect(hana, 'b17-final');
    return url;
}
export async function roster({ hana, guardian, sami, inspect }) {
    await open(guardian, await find(guardian, 'Family practice'));
    const list = item(guardian, 'agreement-learner');
    assert.equal(await list.count(), 2);
    await list.filter({ hasText: /Mathematics.*Grade 10/ }).waitFor();
    await list.filter({ hasText: /Physics.*Grade 11/ }).waitFor();
    await enter(guardian, 'agreement-edit');
    await field(guardian, 'amount').fill('800');
    await price(guardian, 80000);
    await inspect(guardian, 'family-flat');
    await field(guardian, 'per_person').selectOption('true');
    await field(guardian, 'amount').fill('300');
    await price(guardian, 60000);
    await publish(guardian);
    await inspect(guardian, 'family-person');
    const group = await find(sami, 'Group physics');
    await open(sami, group);
    await price(sami, 60000);
    const count = await item(sami, 'agreement-learner').count();
    assert.ok(count >= 2);
    assert.match(await item(sami, 'agreement-approver').innerText(), /Sami/);
    await inspect(sami, 'group-physics');
    await denied(hana, group);
    await enter(sami, 'agreement-edit');
    await field(sami, 'per_person').selectOption('true');
    await price(sami, 60000 * count, 3000 * count, 57000 * count);
}
export async function support({ hana, tutor, inspect }) {
    const url = await find(hana, 'Support practice');
    await open(hana, url);
    await item(hana, 'agreement-consent').locator('summary').press('Enter');
    await field(hana, 'arrangements').first().press('Space');
    await enter(hana, 'agreement-share');
    await enter(hana, 'agreement-confirm');
    await item(hana, 'agreement-revoke').waitFor();
    await enter(hana, 'agreement-edit');
    await publish(hana);
    await open(tutor, url);
    assert.equal(
        await item(tutor, 'agreement-support').innerText(),
        copy.en.agreements.agWritten,
    );
    assert.ok(!(await tutor.content()).includes('fictional author note'));
    await enter(hana, 'agreement-revoke');
    await enter(hana, 'agreement-confirm');
    await item(hana, 'agreement-blocked').waitFor();
    const [response] = await Promise.all([
        tutor.waitForResponse((r) => r.url().endsWith(url + '/read')),
        open(tutor, url),
    ]);
    assert.equal((await response.json()).history[0].consent.arrangements, null);
    assert.equal(await item(tutor, 'agreement-accept').count(), 0);
    assert.ok(
        !(await item(tutor, 'agreement-support').innerText()).includes(
            copy.en.agreements.agWritten,
        ),
    );
    await inspect(tutor, 'withdrawn');
}
