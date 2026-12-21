import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { join } from 'node:path';
import {
    revokeProfileAccess,
    work,
    workspaceAccounts,
    workspaceSession,
} from './accounts.mjs';
import { savePreference, setTheme } from './accessibility.mjs';
import { copy, languages, selectLanguage } from './language.mjs';
import { checkReflow, inspectLocalized, layoutChecks } from './layout.mjs';
import { audit, submit } from './owner.mjs';
import { recordTrees } from './semantics.mjs';

const { EVIDENCE_DIR: dir } = process.env;
const accounts = workspaceAccounts();
const { chromium } = createRequire(import.meta.url)(
    process.env.PLAYWRIGHT_PATH || 'playwright',
);
const browser = await chromium.launch();
const errors = [];
const test = (p, id) => p.locator('[data-test="' + id + '"]');
const field = (p, name) => p.locator('main [name="' + name + '"]');
const enter = (p, id) => test(p, id).press('Enter');
const tutorPath = '/profile/tutor';
const intro = 'I am preparing my study plan in physics.';
const feedback = 'Please correct the title and replace the evidence.';
const notes = 'Internal reviewer memo';
const biography =
    'I teach mathematics and physics through worked examples and guided practice.';
const decision = 'I reviewed this submission and its supporting information.';
const status = (p, value) =>
    p
        .locator('[data-test="verification-status"]')
        .first()
        .and(p.locator('[data-status="' + value + '"]'))
        .waitFor();
const props = async (p) =>
    JSON.parse(await p.locator('script[data-page=app]').textContent()).props;

async function login(key) {
    const p = await workspaceSession(browser, errors, accounts, key);
    p.on('console', (msg) => {
        if (
            msg.type() === 'error' &&
            !/^Failed to load resource:.*\b40[134]\b/.test(msg.text())
        )
            errors.push('console error');
    });
    p.on('requestfailed', (req) => {
        if (req.failure()?.errorText !== 'net::ERR_ABORTED')
            errors.push('failed ' + req.resourceType());
    });
    return p;
}

async function inspect(p, name) {
    for (const code of Object.keys(languages)) {
        if (code !== 'en') await selectLanguage(p, code, { keyboard: true });
        await inspectLocalized(p, code, name);
        await p.setViewportSize({ width: 1280, height: 900 });
        await checkReflow(p, code, name);
    }
    await selectLanguage(p, 'en', { keyboard: true });
    await p.evaluate(() => scrollTo(0, 0));
    await p.screenshot({
        path: join(dir, name + '.png'),
        animations: 'disabled',
        fullPage: name === 'public-tutor',
    });
    if (name === 'public-tutor') {
        await p.setViewportSize({ width: 375, height: 812 });
        await checkReflow(p, 'en', name);
        await p.screenshot({
            path: join(dir, 'public-tutor-mobile.png'),
            animations: 'disabled',
            fullPage: true,
        });
        await p.setViewportSize({ width: 1280, height: 900 });
    }
    console.log('Checked all locales and layouts', name);
}

async function enlarged(p) {
    await setTheme(p, 'en', 'system', 'dark');
    await setTheme(p, 'en', 'dark', 'light');
    await setTheme(p, 'en', 'light', 'system');
    const date = field(p, 'qualifications.0.completed_on');
    const calendars = p.locator('[id="pr-qualifications.0.completed_on-hint"]');
    const before = await calendars.innerText();
    await p.getByTestId('accessibility').first().press('Enter');
    const dialog = p.getByRole('dialog');
    for (const [name, value] of [
        ['calendar', 'ethiopian'],
        ['textSize', '200'],
    ])
        await savePreference(p, () =>
            dialog.locator('select[name=' + name + ']').selectOption(value),
        );
    for (const key of ['contrast', 'reducedMotion', 'spacing'])
        await savePreference(p, () =>
            dialog.locator('input[name=' + key + ']').press('Space'),
        );
    await p.keyboard.press('Escape');
    await dialog.waitFor({ state: 'detached' });
    assert.notEqual(await calendars.innerText(), before);
    assert.equal(await date.inputValue(), '2020-06-01');
    await p.setViewportSize({ width: 320, height: 875 });
    await checkReflow(p, 'en', 'enlarged profile editor');
    await date.focus();
    await p.screenshot({
        path: join(dir, 'profile-mobile.png'),
        animations: 'disabled',
    });
    await p.getByTestId('accessibility').first().press('Enter');
    await savePreference(p, () =>
        dialog.getByTestId('reset-preferences').press('Enter'),
    );
    await p.keyboard.press('Escape');
    await dialog.waitFor({ state: 'detached' });
    await p.setViewportSize({ width: 1440, height: 920 });
}

async function fixture(p, label) {
    const png = await p.evaluate((label) => {
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 400;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#1455af';
        ctx.fillRect(0, 0, 400, 400);
        ctx.fillStyle = '#ffffff';
        ctx.font = 'bold 26px sans-serif';
        ctx.fillText(label, 30, 200);
        return canvas.toDataURL().split(',')[1];
    }, label);
    return {
        name: 'fictional.png',
        mimeType: 'image/png',
        buffer: Buffer.from(png, 'base64'),
    };
}

async function confirm(p, id) {
    if (id.startsWith('submit-')) {
        const missing = await p
            .locator('#pr-submit a[href^="#pr-"]')
            .evaluateAll((links) => links.map((link) => link.hash));
        assert.deepEqual(
            missing,
            [],
            'Saved profile must pass the readiness checks',
        );
        await p.locator('[data-test="' + id + '"]:enabled').waitFor();
    }
    await enter(p, id);
    await p.getByRole('dialog').waitFor();
    return test(p, 'confirm-profile');
}

async function change(p, id, path) {
    const version = Number(await test(p, 'profile-version').textContent());
    if (id === 'upload-evidence') {
        const [response] = await Promise.all([
            p.waitForResponse(
                (r) =>
                    r.request().method() === 'POST' &&
                    /\/profile\/qualifications\/\d+\/evidence$/.test(r.url()),
            ),
            enter(p, id),
        ]);
        assert.ok([302, 303].includes(response.status()));
    } else {
        const button = id.endsWith('-save')
            ? test(p, id)
            : await confirm(p, id);
        await submit(p, button, path);
    }
    await p.waitForFunction(
        (prev) =>
            Number(
                document.querySelector('[data-test="profile-version"]')
                    ?.textContent,
            ) > prev,
        version,
    );
}

async function evidence(p, label) {
    await field(p, 'evidence').setInputFiles(await fixture(p, label));
    await change(p, 'upload-evidence');
    return test(p, 'open-evidence').getAttribute('href');
}

async function basicProfile(member, staff) {
    await member.goto('/profile');
    await status(member, 'draft');
    await field(member, 'display_name').fill('x');
    await field(member, 'introduction').fill(intro);
    await submit(member, test(member, 'basic-save'), '/profile');
    const error = member.locator('#pr-display_name-error');
    await error.waitFor();
    assert.equal(await error.innerText(), copy.en.verification.vField);
    await selectLanguage(member, 'am', { keyboard: true });
    assert.equal(await error.innerText(), copy.am.verification.vField);
    assert.equal(await field(member, 'introduction').inputValue(), intro);
    await selectLanguage(member, 'en', { keyboard: true });
    await field(member, 'display_name').fill('Hana Demo');
    await change(member, 'basic-save', '/profile');
    const [picker] = await Promise.all([
        member.waitForEvent('filechooser'),
        enter(member, 'photo-open'),
    ]);
    await picker.setFiles(await fixture(member, 'Demo photo'));
    await test(member, 'photo-preview').waitFor();
    await enter(member, 'photo-save');
    await member
        .locator('main [data-test=profile-avatar] img')
        .first()
        .waitFor();
    await test(member, 'allow-portrait').waitFor();
    await inspect(member, 'member-profile');
    await change(member, 'submit-basic', '/profile/basic/submit');
    await status(member, 'pending');
    await openReview(staff, true);
    await staff.getByText(intro, { exact: true }).waitFor();
    await decide(staff, 'approved');
    await member.reload();
    await status(member, 'approved');
    await member.getByText(decision, { exact: true }).waitFor();
    await inbox(member, 'inboxBasicApproved');
}

async function tutorProfile(p) {
    await p.goto(tutorPath);
    await status(p, 'draft');
    assert.equal(await test(p, 'writing-bio').count(), 0);
    await enter(p, 'add-qualification');
    await enter(p, 'add-experience');
    for (const [name, value] of Object.entries({
        headline: 'Science lessons',
        biography,
        'qualifications.0.title': 'Science education',
        'qualifications.0.institution': 'Demo College',
        'qualifications.0.field': 'Physics',
        'qualifications.0.completed_on': '2020-06-01',
        'experience.0.title': 'Tutor',
        'experience.0.description': 'Small groups and individual lessons',
        'experience.0.starts_on': '2021-10-01',
        'experience.0.ends_on': '2023-06-01',
        rate: '320.25',
    }))
        await field(p, name).fill(value);
    for (const [group, code] of [
        ['subjectMath', 'gradeNine'],
        ['subjectPhysics', 'gradeEleven'],
        ['teaching_language', 'teachEnglish'],
        ['method', 'methodPractice'],
        ['format', 'formatOnline'],
        ['format', 'formatInPerson'],
        ['area', 'areaBahirDar'],
        ['accommodation', 'supportCaptions'],
    ])
        await p
            .locator('input[name="' + group + '"][value="' + code + '"]')
            .press('Space');
    await field(p, 'unit').selectOption('hour');
    for (const [i, format] of ['formatOnline', 'formatInPerson'].entries()) {
        await enter(p, 'add-period');
        const prefix = 'availability.' + i + '.';
        await field(p, prefix + 'day').selectOption(String(i + 1));
        await field(p, prefix + 'format').selectOption(format);
        await field(p, prefix + 'start').fill('09:00');
        await field(p, prefix + 'end').fill('10:00');
    }
    await inspect(p, 'tutor-editor');
    await enlarged(p);
    assert.equal(await field(p, 'biography').inputValue(), biography);
    await change(p, 'tutor-save', tutorPath);
    await change(p, 'allow-portrait', '/profile/portrait');
    const original = await evidence(p, 'Demo evidence');
    await change(p, 'submit-tutor', '/profile/tutor/submit');
    await status(p, 'pending');
    return original;
}

async function inbox(member, key) {
    work();
    await member.goto('/notifications');
    await member
        .locator('main')
        .getByText(copy.en.verification[key], { exact: false })
        .first()
        .waitFor();
    assert.ok(!(await member.locator('main').innerText()).includes(notes));
}

async function openReview(p, inspectQueue = false) {
    await p.goto('/staff/verifications');
    if (inspectQueue) await inspect(p, 'review-queue');
    await test(p, 'open-verification')
        .filter({ hasText: 'Hana Demo' })
        .first()
        .press('Enter');
    await field(p, 'feedback').waitFor();
    await status(p, 'pending');
    return new URL(p.url()).pathname;
}

async function openEvidence(staff) {
    const href = await test(staff, 'open-evidence').getAttribute('href');
    const response = await staff.request.get(href);
    assert.equal(response.status(), 200);
    assert.match(response.headers()['cache-control'], /no-store/);
    assert.match(response.headers()['content-type'], /^image\//);
    return href;
}

async function decide(p, result, expectedError) {
    await field(p, 'feedback').fill(
        result === 'rejected' ? feedback : decision,
    );
    await field(p, 'notes').fill(notes);
    const button = await confirm(p, 'review-' + result);
    await submit(p, button, new URL(p.url()).pathname);
    if (expectedError) {
        await p
            .locator('main [role=alert]')
            .filter({ hasText: copy.en.verification[expectedError] })
            .first()
            .waitFor();
    } else await status(p, result);
}

async function corrections(member, staff, guest, original) {
    await openReview(staff);
    await staff.getByText(biography, { exact: true }).waitFor();
    await inspect(staff, 'review-detail');
    const initial = await openEvidence(staff);
    const denied = await guest.request.get(initial, {
        headers: { Accept: 'application/json' },
        maxRedirects: 0,
    });
    assert.ok([401, 403, 404].includes(denied.status()));
    await decide(staff, 'rejected');
    await member.reload();
    await status(member, 'rejected');
    await member.getByText(feedback, { exact: true }).first().waitFor();
    assert.ok(!JSON.stringify(await props(member)).includes(notes));
    await field(member, 'headline').fill('Math and physics lessons');
    await change(member, 'tutor-save', tutorPath);
    assert.notEqual(await evidence(member, 'Corrected evidence'), original);
    await change(member, 'submit-tutor', '/profile/tutor/submit');
    const previous = await openReview(staff);
    await openEvidence(staff);
    await evidence(member, 'Final evidence');
    await status(member, 'invalidated');
    await change(member, 'submit-tutor', '/profile/tutor/submit');
    await decide(staff, 'approved', 'vStale');
    const latest = await openReview(staff);
    assert.notEqual(latest, previous);
    await decide(staff, 'approved', 'vInspect');
    const current = await openEvidence(staff);
    await decide(staff, 'approved');
    await member.reload();
    await status(member, 'approved');
    await inbox(member, 'inboxTutorApproved');
    const owner = await login('owner');
    await audit(owner, 'eventVerificationApproved');
    await owner.context().close();
    return { latest, current };
}

async function publicView(member, guest, staff, { latest, current }) {
    await member.goto('/profile/preview');
    const draft = await props(member);
    assert.ok(draft.privatePreview);
    await inspect(member, 'profile-preview');
    await member.goto(tutorPath);
    await change(member, 'publish-profile', '/profile/publication');
    const url = await member
        .locator('main a[href^="/tutors/"]')
        .getAttribute('href');
    const response = await guest.goto(url);
    assert.equal(response.status(), 200);
    const page = await props(guest);
    assert.equal(page.privatePreview, false);
    assert.equal(page.tutor.verified, true);
    const visible = ({ portrait: _portrait, version: _version, ...details }) =>
        details;
    assert.deepEqual(visible(page.tutor), visible(draft.tutor));
    const html = await response.text();
    for (const forbidden of [
        intro,
        notes,
        feedback,
        accounts.member.mobile,
        current.split('/').at(-1),
        'evidence_uuid',
        '/profile/evidence/',
    ])
        assert.ok(
            !html.includes(forbidden),
            'Public response leaked a private field',
        );
    await test(guest, 'public-tutor')
        .getByText(biography, { exact: true })
        .waitFor();
    assert.match(
        await test(guest, 'public-tutor').innerText(),
        /ETB\s*320\.25/,
    );
    assert.equal(await test(guest, 'translate-bio').count(), 0);
    const photo = test(guest, 'public-tutor').locator('img');
    await photo.waitFor();
    const src = await photo.getAttribute('src');
    assert.equal((await guest.request.get(src)).status(), 200);
    await inspect(guest, 'public-tutor');
    await change(member, 'hide-portrait', '/profile/portrait');
    await guest.reload();
    await test(guest, 'public-tutor')
        .getByText('HD', { exact: true })
        .waitFor();
    assert.equal(await photo.count(), 0);
    assert.equal((await guest.request.get(src)).status(), 404);
    await change(member, 'hide-profile', '/profile/publication');
    assert.equal((await guest.request.get(url)).status(), 404);
    await change(member, 'publish-profile', '/profile/publication');
    assert.equal((await guest.request.get(url)).status(), 200);
    await staff.goto(latest);
    await decide(staff, 'revoked');
    await member.reload();
    await status(member, 'revoked');
    assert.equal((await guest.request.get(url)).status(), 404);
}

async function lostGrant(member, staff) {
    await change(member, 'submit-tutor', '/profile/tutor/submit');
    const path = await openReview(staff);
    const link = await openEvidence(staff);
    await field(staff, 'feedback').fill(decision);
    const button = await confirm(staff, 'review-approved');
    revokeProfileAccess(accounts);
    const [response] = await Promise.all([
        staff.waitForResponse(
            (r) =>
                r.request().method() === 'POST' &&
                new URL(r.url()).pathname === path,
        ),
        button.press('Enter'),
    ]);
    assert.ok([403, 404].includes(response.status()));
    assert.ok(
        [403, 404].includes(
            (await staff.request.get(link, { maxRedirects: 0 })).status(),
        ),
    );
    await member.reload();
    await status(member, 'pending');
}

try {
    const member = await login('member');
    const staff = await login('b');
    const guest = await login('guest');
    await basicProfile(member, staff);
    const original = await tutorProfile(member);
    const approved = await corrections(member, staff, guest, original);
    await publicView(member, guest, staff, approved);
    await lostGrant(member, staff);
    assert.deepEqual(errors, []);
    recordTrees(dir, 'profiles');
    console.log(
        'Member, tutor, reviewer, withdrawal and revoked permissions passed',
        layoutChecks,
    );
} catch (error) {
    console.error(
        'Profile browser journey failed',
        error.name,
        error.stack
            .split('\n')
            .filter((s) => s.includes('tests/Browser/'))
            .slice(0, 6),
        errors,
    );
    if (error.name === 'AssertionError')
        console.error(error.message.slice(0, 180));
    process.exitCode = 1;
} finally {
    await browser.close();
}
