import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { workspaceAccounts, workspaceSession } from './accounts.mjs';
import { commission } from './commission.mjs';
import { copy, selectLanguage } from './language.mjs';
import { layoutChecks } from './layout.mjs';
import {
    audit,
    confirm,
    control,
    openSettings,
    post,
    review,
    simulated,
    submit,
} from './owner.mjs';
import {
    beforePublication,
    afterPublication,
    suggest,
} from './published-help.mjs';
import { checkTree, recordTrees } from './semantics.mjs';

const { chromium } = createRequire(import.meta.url)(
    process.env.PLAYWRIGHT_PATH || 'playwright',
);
const accounts = workspaceAccounts();
const browser = await chromium.launch();
const errors = [];
const session = (key) => workspaceSession(browser, errors, accounts, key);
const edit = '/owner/content';
const change = 'Your next lesson.';
const updatedFAQ =
    'Choose Get started, then verify your mobile number to continue.';
const amharic = 'የእርስዎን አስተማሪ ይምረጡ።';
const names = { en: 'Boru Learning', am: 'ቦሩ ትምህርት' };

async function siteName(page, name) {
    const brand = page.locator('header .brand');
    assert.equal(await brand.textContent(), name);
    const copyright = await page.locator('footer strong').textContent();
    assert.ok(copyright.endsWith(' ' + name));
}

async function headline(page, text) {
    const heading = control(page, 'hero-headline');
    await heading.filter({ hasText: text }).waitFor();
    assert.equal((await heading.innerText()).trim(), text);
}

// The disabled suite deliberately begins before public content seeding.
async function fallback(guest) {
    assert.equal(await guest.getByTestId('assistant-open').count(), 0);
    await selectLanguage(guest, 'am', { keyboard: true });
    await control(guest, 'site-fallback')
        .filter({ hasText: copy.am.site.siteFallback })
        .waitFor();
    await headline(guest, copy.en.published.headline);
    assert.equal(await guest.locator('main h1').getAttribute('lang'), 'en');
    // workspaceAccounts() already verified the live isolated database and login.
    execFileSync(
        'php',
        ['artisan', 'db:seed', '--class=PublicContentSeeder', '--quiet'],
        {
            env: {
                ...process.env,
                APP_ENV: 'testing',
                SMS_CATCHER_ENABLED: 'false',
            },
            stdio: 'pipe',
            timeout: 45000,
        },
    );
    await guest.reload();
    await headline(guest, copy.am.published.headline);
    assert.equal(await control(guest, 'site-fallback').count(), 0);
    await selectLanguage(guest, 'en', { keyboard: true });
    await headline(guest, copy.en.published.headline);
    console.log(
        'No unpublished translation used, published Amharic replaced the English fallback',
    );
}

async function changeVersion(owner, action, locale = 'en') {
    const version = control(owner, 'content-version');
    const current = Number(await version.textContent());
    const path = edit + '/' + locale + '/' + action;
    if (action === 'draft')
        await submit(owner, control(owner, 'content-save'), path);
    else await confirm(owner, 'content-' + action, path);
    await version
        .filter({ hasText: new RegExp('^\\s*' + (current + 1) + '\\s*$') })
        .waitFor();
}

async function preview(owner, guest, locale, title) {
    const trigger = control(owner, 'content-preview');
    const url = new URL(await trigger.getAttribute('href'), owner.url());
    const path = url.pathname;
    assert.equal(url.origin, process.env.APP_URL);
    assert.match(path, /^\/owner\/content\/\d+\/preview$/);
    const denied = await guest.request.get(url.href, {
        headers: { Accept: 'application/json' },
        maxRedirects: 0,
    });
    assert.equal(denied.status(), 401);
    const body = await denied.text();
    assert.ok(!body.includes(title) && !body.includes(names[locale]));

    const [response] = await Promise.all([
        owner.waitForResponse(
            (r) =>
                new URL(r.url()).pathname === path &&
                r.request().isNavigationRequest(),
        ),
        trigger.press('Enter'),
    ]);
    assert.equal(response.status(), 200);
    assert.match(response.headers()['cache-control'], /no-store/);
    assert.match(response.headers()['x-robots-tag'], /noindex/);
    assert.equal(response.headers()['referrer-policy'], 'no-referrer');
    await headline(owner, title);
    await siteName(owner, names[locale]);
    assert.equal(await owner.getByTestId('assistant-open').count(), 0);
    await checkTree(owner, locale, 'draft-preview');
    await owner
        .locator(`a[href="/owner/content?locale=${locale}"]`)
        .first()
        .press('Enter');
    await owner.waitForURL('**/owner/content?locale=' + locale);
    assert.equal(await control(owner, 'content-headline').inputValue(), title);
    assert.equal(
        await control(owner, 'content-name').inputValue(),
        names[locale],
    );
}

async function competingEdits(owner, heading) {
    const path = edit + '/en/draft';
    const local = 'Keep my unsaved wording.';
    const saved = 'Draft from another tab.';
    await heading.fill(local);
    const other = await post(owner, path, {
        version: 1,
        fields: { ...copy.en.published, headline: saved },
        popular: ['subjectMath', 'subjectEnglish', 'subjectPhysics'],
    });
    assert.ok([302, 303].includes(other.status()));
    const save = control(owner, 'content-save');
    await submit(owner, save, path);
    await owner.locator('main [role=alert]').first().waitFor();
    assert.equal(await heading.inputValue(), local);
    assert.equal(await save.isEnabled(), false);
    assert.equal(await control(owner, 'content-publish').count(), 0);
    assert.equal(await control(owner, 'content-preview').count(), 0);
    owner.once('dialog', (dialog) => dialog.accept());
    await owner.reload();
    assert.equal(await heading.inputValue(), saved);
    console.log('Conflicting edit preserved locally, latest draft unchanged');
}

async function english(owner, guest) {
    await openSettings(owner, edit);
    const heading = control(owner, 'content-headline');
    assert.equal(await heading.inputValue(), copy.en.published.headline);
    if (simulated) {
        await heading.fill('Find a tutor for your next lesson.');
        await review(owner, 'owner', async () =>
            assert.equal(
                await heading.inputValue(),
                'Find a tutor for your next lesson.',
            ),
        );
    } else await competingEdits(owner, heading);
    await heading.fill(change);
    await control(owner, 'content-name').fill(names.en);
    await control(owner, 'content-faq').locator('summary').press('Enter');
    await control(owner, 'content-faqAccountA').fill(updatedFAQ);
    await changeVersion(owner, 'draft');
    const stale = await post(owner, edit + '/en/draft', {
        version: 1,
        fields: copy.en.published,
        popular: ['subjectMath'],
    });
    assert.equal(stale.status(), 422);
    assert.ok((await stale.json()).errors.version);
    const response = await guest.reload();
    const body = await response.text();
    assert.ok(!body.includes(updatedFAQ) && !body.includes(names.en));
    await headline(guest, copy.en.published.headline);
    await siteName(guest, copy.en.published.name);
    if (simulated) {
        await preview(owner, guest, 'en', change);
        await beforePublication(guest, updatedFAQ);
    }
    await changeVersion(owner, 'publish');
    if (simulated) {
        await afterPublication(guest, updatedFAQ);
        await audit(owner, 'eventContentPublished');
        assert.ok(
            !(await owner.locator('main').innerText()).includes(updatedFAQ),
        );
        await openSettings(owner, edit);
    }
    await guest.reload();
    await headline(guest, change);
    await siteName(guest, names.en);
    await guest.goto('/faq');
    await guest
        .locator('summary')
        .filter({ hasText: copy.en.published.faqAccountQ })
        .press('Enter');
    await guest.getByText(updatedFAQ, { exact: true }).first().waitFor();
    await guest.goto('/');
    console.log(
        'Private draft, public headline and registration FAQ publication passed',
    );
}

async function localized(owner, guest) {
    const locale = control(owner, 'content-locale');
    await locale.selectOption('am');
    await owner.waitForURL('**/owner/content?locale=am');
    await owner.locator('[data-test=content-headline][lang=am]').waitFor();
    const title = control(owner, 'content-headline');
    assert.equal(await title.inputValue(), copy.am.published.headline);
    await title.fill('');
    await control(owner, 'content-name').fill(names.am);
    await suggest(owner);
    await changeVersion(owner, 'draft', 'am');
    assert.equal(await control(owner, 'content-publish').isEnabled(), false);
    await selectLanguage(guest, 'am', { keyboard: true });
    await headline(guest, copy.am.published.headline);
    await siteName(guest, copy.am.published.name);
    await selectLanguage(guest, 'en', { keyboard: true });
    await headline(guest, change);
    await title.fill(amharic);
    await changeVersion(owner, 'draft', 'am');
    await preview(owner, guest, 'am', amharic);
    await changeVersion(owner, 'publish', 'am');
    await headline(guest, change);
    await guest.reload();
    await headline(guest, change);
    for (const code of ['am', 'om', 'ti', 'so', 'aa', 'en']) {
        await selectLanguage(guest, code, { keyboard: true });
        await headline(
            guest,
            code === 'am'
                ? amharic
                : code === 'en'
                  ? change
                  : copy[code].published.headline,
        );
        await siteName(guest, names[code] ?? copy[code].published.name);
    }
    await changeVersion(owner, 'restore', 'am');
    await selectLanguage(guest, 'am', { keyboard: true });
    await headline(guest, copy.am.published.headline);
    await siteName(guest, copy.am.published.name);
    await selectLanguage(guest, 'en', { keyboard: true });
    await headline(guest, change);
    await siteName(guest, names.en);
    await locale.selectOption('en');
    await owner.waitForURL('**/owner/content?locale=en');
    await owner.locator('[data-test=content-headline][lang=en]').waitFor();
    assert.equal(await title.inputValue(), change);
    console.log(
        'Incomplete draft, independent publication and six languages passed',
    );
}

async function restrictions(owner, staff) {
    const member = await session('member');
    for (const path of [edit, '/owner/commission']) {
        assert.equal((await member.request.get(path)).status(), 403);
    }
    await member.context().close();
    const forbidden = await post(staff, edit + '/en/publish', {
        version: 1,
        reason: 'correction',
    });
    assert.equal(forbidden.status(), 403);
    const path = '/owner/staff/' + accounts.b.id;
    await owner.goto(path);
    await confirm(owner, 'suspend', path + '/status', 'security');
    await control(owner, 'reactivate').waitFor();
    await staff.goto('/dashboard');
    assert.equal(new URL(staff.url()).pathname, '/login');
    console.log(
        'Member, unrelated staff permission and revoked session denied',
    );
}

try {
    const guest = await session('guest');
    if (!simulated) await fallback(guest);
    const owner = await session('owner');
    await english(owner, guest);
    if (simulated) await localized(owner, guest);
    await changeVersion(owner, 'restore');
    await guest.reload();
    await headline(guest, copy.en.published.headline);
    await siteName(guest, copy.en.published.name);
    await audit(owner, 'eventContentRestored');
    const staff = simulated ? await session('b') : null;
    await commission(owner, staff);
    if (simulated) await restrictions(owner, staff);
    assert.deepEqual(errors, []);
    recordTrees(
        process.env.EVIDENCE_DIR,
        simulated ? 'publication' : 'publication-disabled',
    );
    console.log(
        'Owner workflows passed',
        simulated ? layoutChecks : 'with AI disabled',
    );
} catch (error) {
    console.error(
        'Publication check failed',
        error.name,
        error.stack
            .split('\n')
            .filter((s) => s.includes('tests/Browser/'))
            .slice(0, 6),
        errors,
    );
    if (error.name === 'AssertionError')
        console.error(error.message.slice(0, 220));
    process.exitCode = 1;
} finally {
    await browser.close();
}
