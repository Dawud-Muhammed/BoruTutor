import assert from 'node:assert/strict';
import { copy } from './language.mjs';

const target = 'Hewan Tadesse';
const item = (page, name) => page.locator('[data-test="' + name + '"]');
const hasTutor = (page) => item(page, 'find-card').filter({ hasText: target });

export async function changeDecision(reviewer) {
    await reviewer.goto(
        '/staff/verifications?status=approved&kind=tutor&q=Hewan',
    );
    await item(reviewer, 'open-verification')
        .filter({ hasText: target })
        .press('Enter');
    await reviewer
        .locator('[data-test="verification-status"][data-status="approved"]')
        .first()
        .waitFor();
    await reviewer
        .locator('main [name="feedback"]')
        .fill(
            'This test tutor no longer meets the professional eligibility requirement.',
        );
    await item(reviewer, 'review-revoked').press('Enter');
    await reviewer
        .getByRole('dialog')
        .getByText(target, { exact: true })
        .waitFor();
    await item(reviewer, 'confirm-profile').press('Enter');
    await reviewer
        .locator('[data-test="verification-status"][data-status="revoked"]')
        .first()
        .waitFor();
}

async function compare(page, status) {
    const [response] = await Promise.all([
        page.waitForResponse(
            (r) =>
                new URL(r.url()).pathname === '/tutors/compare' &&
                r.request().method() === 'POST',
        ),
        item(page, 'compare-open').press('Enter'),
    ]);
    assert.equal(response.status(), status);
    if (status === 200) {
        await item(page, 'compare-card').filter({ hasText: target }).waitFor();
    } else {
        await page
            .getByRole('dialog')
            .getByText(copy.en.market.savedMissing)
            .waitFor();
        assert.equal(await item(page, 'compare-card').count(), 0);
        // The UI handles a rejection using its HTTP status alone. Verify the
        // protected response body on a separate, fully consumed read as well.
        const request = response.request();
        const headers = request.headers();
        const repeat = await page.request.post('/tutors/compare', {
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': headers['x-xsrf-token'],
                'X-Profile-Scope': headers['x-profile-scope'],
            },
            data: request.postDataJSON(),
            maxRedirects: 0,
        });
        assert.equal(repeat.status(), 404);
        assert.ok(!(await repeat.text()).includes(target));
    }
    await page.keyboard.press('Escape');
    await page.getByRole('dialog').waitFor({ state: 'detached' });
}

export async function revoke({ page, reviewer, check, capture }) {
    assert.equal(process.env.APP_ENV, 'testing');
    assert.equal(process.env.DB_DATABASE, 'borututor_test');
    await page.goto('/tutors?q=Hewan');
    const card = hasTutor(page);
    await card.waitFor();
    const profile = await item(card, 'find-profile').getAttribute('href');
    const save = item(card, 'save-tutor');
    if ((await save.getAttribute('aria-pressed')) === 'false')
        await save.press('Enter');
    await card
        .locator('[data-test="save-tutor"][aria-pressed="true"]')
        .waitFor();
    await item(card, 'compare-pick').press('Space');
    await compare(page, 200);
    const saved = await page.context().newPage();
    saved.setDefaultTimeout(14000);
    saved.setDefaultNavigationTimeout(30000);
    console.log('Eligible tutor saved and compared before review');
    try {
        await saved.route('**/*', (route) =>
            new URL(route.request().url()).origin === new URL(page.url()).origin
                ? route.continue()
                : route.abort(),
        );
        await saved.goto('/saved-tutors');
        await hasTutor(saved).waitFor();
        await changeDecision(reviewer);
        console.log('Reviewer revoked professional approval');
        await compare(page, 404);
        await page.reload();
        await item(page, 'find-empty').waitFor();
        assert.equal(await card.count(), 0);
        assert.equal((await page.request.get(profile)).status(), 404);
        await saved.reload();
        const unavailable = item(saved, 'saved-unavailable');
        await unavailable.waitFor();
        assert.ok(!(await saved.locator('main').innerText()).includes(target));
        await check(saved);
        await capture(saved, 'saved-unavailable');
        const [removal] = await Promise.all([
            saved.waitForResponse(
                (r) =>
                    r.request().method() === 'DELETE' &&
                    new URL(r.url()).pathname.startsWith('/saved-tutors/'),
            ),
            item(unavailable, 'save-tutor').press('Enter'),
        ]);
        assert.ok(removal.ok());
        await unavailable.waitFor({ state: 'detached' });
        await saved.reload();
        await saved.locator('main h1').first().waitFor();
        assert.equal(await unavailable.count(), 0);
    } finally {
        await saved.close();
    }
    console.log(
        'Reviewer revocation removed the tutor from fresh search, profile, comparison and saved reads. Private removal succeeded.',
    );
}
