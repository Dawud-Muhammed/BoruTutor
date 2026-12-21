import assert from 'node:assert/strict';
import { copy } from './language.mjs';

const tutors = [
    { name: 'Mahlet Abebe', amount: 300, unit: copy.en.profiles.prHourly },
    { name: 'Samrawit Hailu', amount: 600, unit: copy.en.profiles.prSession },
    { name: 'Dawit Yilma', amount: 450, unit: copy.en.profiles.prHourly },
];
const item = (root, key) => root.locator('[data-test="' + key + '"]');
const result = (page, name) =>
    item(page, 'find-card').filter({ hasText: name });
const compared = (page, name) =>
    item(page, 'compare-card').filter({ hasText: name });

async function changeSaved(page, name, save) {
    const card = result(page, name);
    const button = item(card, 'save-tutor');
    await button.waitFor();
    assert.equal(await button.getAttribute('aria-pressed'), String(!save));
    const [response] = await Promise.all([
        page.waitForResponse(
            (r) =>
                new URL(r.url()).pathname.startsWith('/saved-tutors/') &&
                r.request().method() === (save ? 'PUT' : 'DELETE'),
        ),
        button.press('Enter'),
    ]);
    assert.ok(response.ok());
    assert.equal((await response.json()).saved, save);
    if (save) await card.locator('[aria-pressed=true]').waitFor();
    else await card.waitFor({ state: 'detached' });
}

async function compare(page) {
    for (const { name } of tutors) {
        const checkbox = item(result(page, name), 'compare-pick');
        if (!(await checkbox.isChecked())) await checkbox.press('Space');
        assert.ok(await checkbox.isChecked());
    }
    assert.equal(
        await item(page, 'compare-pick').and(page.locator(':enabled')).count(),
        3,
    );
    await item(page, 'compare-open').press('Enter');
    for (const { name, amount, unit } of tutors) {
        const card = compared(page, name);
        const price = await card.locator('p').first().innerText();
        assert.ok(
            price.includes('ETB') &&
                price.includes(String(amount)) &&
                price.includes(unit),
        );
    }
}

export async function privateList({ page, other, check, capture, narrow }) {
    const url =
        '/tutors?subject=subjectPhysics&grade=gradeEleven&format=formatInPerson&area=areaBahirDar&radius=5&sort=nearest';
    const suffix = narrow ? '-mobile' : '';
    await page.goto(url);
    for (const { name } of tutors) await changeSaved(page, name, true);
    await page.goto('/saved-tutors');
    for (const { name } of tutors) await result(page, name).waitFor();
    await check(page);
    await capture(page, 'saved' + suffix);

    await other.goto('/saved-tutors');
    await other.locator('main h1').first().waitFor();
    for (const { name } of tutors)
        assert.equal(await result(other, name).count(), 0);
    await other.goto(url);
    for (const { name } of tutors) {
        const save = item(result(other, name), 'save-tutor');
        assert.equal(await save.getAttribute('aria-pressed'), 'false');
    }
    for (const { name } of tutors) await changeSaved(page, name, false);
    await page.reload();
    await page.locator('main h1').first().waitFor();
    for (const { name } of tutors)
        assert.equal(await result(page, name).count(), 0);
    console.log('Private saves, isolation across Members and removal passed');

    await page.goto(url);
    await compare(page);
    await check(page);
    await capture(page, 'compare' + suffix);
    const first = tutors[0].name;
    await compared(page, first).getByRole('link').press('Enter');
    await item(page, 'public-tutor')
        .getByText(first, { exact: true })
        .first()
        .waitFor();
    const back = page.locator('main a[href^="/tutors?"]');
    // Laravel canonicalizes query parameter order on full-page loads.
    const query = (path) => {
        const params = new URL(path, page.url()).searchParams;
        params.sort();
        return params.toString();
    };
    assert.equal(query(await back.getAttribute('href')), query(url));
    await back.press('Enter');
    await result(page, first).waitFor();
    await compare(page);
    await item(compared(page, first), 'compare-remove').press('Enter');
    await compared(page, first).waitFor({ state: 'detached' });
    await compared(page, tutors[1].name).waitFor();
    assert.equal(await item(page, 'compare-card').count(), 2);
    await page.keyboard.press('Escape');
    await page.getByRole('dialog').waitFor({ state: 'detached' });
    assert.equal(
        await item(result(page, first), 'compare-pick').isChecked(),
        false,
    );
    await item(page, 'compare-clear').press('Enter');
    await item(page, 'compare-bar').waitFor({ state: 'detached' });
    console.log(
        'Comparison selection limit, mixed pricing, profile return and removal passed',
    );
}
