import assert from 'node:assert/strict';
import { copy, selectLanguage } from './language.mjs';

const field = (page, name) => page.locator('[data-test="family-' + name + '"]');
const value = async (page, name) =>
    Number(
        await field(page, 'learner')
            .locator('option')
            .filter({ hasText: name })
            .getAttribute('value'),
    );
const select = async (page, id) => {
    await field(page, 'learner').selectOption(String(id));
    await page.waitForURL(
        (url) => (url.searchParams.get('learner') ?? '') === String(id),
    );
    await page.locator('#preparation [data-test="family-new"]').waitFor();
    assert.equal(await field(page, 'learner').inputValue(), String(id));
};
const responseStatus = (response) =>
    typeof response.status === 'function' ? response.status() : response.status;

export async function family({ session, capture, check, post, mobile }) {
    const guardian = await session('guardian', '/family');
    const learner = await session('member', '/family');
    const input = field(guardian, 'mobile');
    await input.fill('123');
    await input.press('Enter');
    await guardian.locator('#family-mobile-error').waitFor();
    const locale = await guardian.locator('html').getAttribute('lang');
    const second = locale === 'am' ? 'en' : 'am';
    await selectLanguage(guardian, second, { keyboard: true });
    assert.equal(
        await guardian.locator('#family-mobile-error').innerText(),
        copy[second].mobile.invalid,
    );
    assert.equal(await input.inputValue(), '123');
    await selectLanguage(guardian, locale, { keyboard: true });
    await input.fill(await mobile('member'));
    await field(guardian, 'send').press('Enter');
    await guardian
        .getByText(copy[locale].family.familySent, { exact: true })
        .waitFor();
    assert.equal(
        await guardian
            .locator('main')
            .getByText('Feven Sample', { exact: true })
            .count(),
        0,
    );
    await learner.reload();
    const incoming = learner.locator('[data-test^="family-accept-"]').first();
    await incoming.waitFor();
    const id = Number(
        (await incoming.getAttribute('data-test')).split('-').at(-1),
    );
    await field(learner, 'link-' + id)
        .getByText('Almaz Example', { exact: true })
        .waitFor();
    await incoming.press('Enter');
    await field(learner, 'confirm').waitFor();
    await check(learner);
    await field(learner, 'confirm').press('Enter');
    await field(learner, 'revoke-' + id).waitFor();
    await guardian.reload();
    assert.equal(await value(guardian, 'Feven Sample'), id);
    await select(guardian, id);
    await field(learner, 'revoke-' + id).press('Enter');
    await field(learner, 'confirm').press('Enter');
    await field(learner, 'revoke-' + id).waitFor({ state: 'detached' });
    const stale = await guardian.request.get('/family?learner=' + id);
    assert.equal(stale.status(), 404);
    await guardian.goto('/family');
    assert.equal(
        await field(guardian, 'learner')
            .locator('option')
            .filter({ hasText: 'Feven Sample' })
            .count(),
        0,
    );

    const hana = await value(guardian, 'Hana Sample');
    const liya = await value(guardian, 'Liya Example');
    const abel = await value(guardian, 'Abel Sample');
    await field(guardian, 'learner').focus();
    await guardian.keyboard.press('ArrowDown');
    await guardian.waitForURL(
        (url) => url.searchParams.get('learner') === String(hana),
    );
    await field(guardian, 'new').press('Enter');
    assert.ok(await field(guardian, 'pick-' + hana).isChecked());
    await field(guardian, 'grade-' + hana).selectOption('gradeNine');
    await select(guardian, liya);
    assert.equal(await field(guardian, 'grade-' + hana).count(), 0);
    await guardian
        .locator('#preparation')
        .evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await capture(guardian, 'linked-learners');
    await select(guardian, '');
    await field(guardian, 'new').press('Enter');
    await field(guardian, 'review').press('Enter');
    await guardian.locator('#family-errors').waitFor();
    assert.equal(
        await guardian.evaluate(() => document.activeElement.id),
        'family-errors',
    );
    await guardian.locator('#family-errors a').first().press('Enter');
    await guardian.evaluate(
        () =>
            new Promise((resolve) =>
                requestAnimationFrame(() => requestAnimationFrame(resolve)),
            ),
    );
    assert.equal(
        await guardian.evaluate(() => document.activeElement.id),
        'family-picks',
    );

    const rows = [
        [hana, 'gradeNine', ['subjectMath', 'subjectEnglish']],
        [liya, 'gradeEleven', ['subjectPhysics', 'subjectMath']],
        [abel, 'gradeTwelve', ['subjectChemistry']],
    ];
    for (const [link, grade, subjects] of rows) {
        await field(guardian, 'pick-' + link).press('Space');
        await field(guardian, 'grade-' + link).selectOption(grade);
        for (const subject of subjects)
            await field(guardian, 'subject-' + link + '-' + subject).press(
                'Space',
            );
    }
    await field(guardian, 'format').selectOption('formatInPerson');
    await field(guardian, 'language').selectOption('teachAmharic');
    await field(guardian, 'payer').selectOption('0');
    await field(guardian, 'customer').selectOption(String(hana));
    await selectLanguage(guardian, second, { keyboard: true });
    assert.equal(
        await field(guardian, 'language').inputValue(),
        'teachAmharic',
    );
    assert.ok(
        await field(
            guardian,
            'subject-' + abel + '-subjectChemistry',
        ).isChecked(),
    );
    await selectLanguage(guardian, locale, { keyboard: true });
    await check(guardian);
    await field(guardian, 'review').press('Enter');
    await field(guardian, 'save').waitFor();
    await check(guardian);
    await capture(guardian, 'mixed-grade');
    await guardian.keyboard.press('Escape');
    await field(guardian, 'save').waitFor({ state: 'detached' });
    assert.equal(
        await guardian.evaluate(() => document.activeElement.dataset.test),
        'family-review',
    );
    await guardian.keyboard.press('Enter');
    await field(guardian, 'save').press('Enter');
    await guardian.waitForURL((url) => url.searchParams.has('roster'));
    const saved = new URL(guardian.url()).searchParams.get('roster');
    await guardian.goto('/family');
    await field(guardian, 'open-' + saved).press('Enter');
    await guardian.waitForURL(
        (url) => url.searchParams.get('roster') === saved,
    );
    for (const [link, grade, subjects] of rows) {
        assert.equal(
            await field(guardian, 'grade-' + link).inputValue(),
            grade,
        );
        for (const subject of subjects)
            assert.ok(
                await field(
                    guardian,
                    'subject-' + link + '-' + subject,
                ).isChecked(),
            );
    }
    assert.equal(await field(guardian, 'payer').inputValue(), '0');
    assert.equal(await field(guardian, 'customer').inputValue(), String(hana));
    const other = await session('second-guardian', '/family');
    const unrelated = await value(other, 'Ruth Sample');
    const rejected = await post(guardian, '/family/roster', {
        roster: Number(saved),
        version: 1,
        format: 'formatInPerson',
        language: 'teachAmharic',
        payer: 0,
        customer: unrelated,
        learners: [
            { link: unrelated, grade: 'gradeNine', subjects: ['subjectMath'] },
        ],
    });
    assert.equal(responseStatus(rejected), 422);
    await guardian.reload();
    assert.equal(await field(guardian, 'customer').inputValue(), String(hana));
}
