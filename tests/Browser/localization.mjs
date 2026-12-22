import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import {
    checkGuestDefaults,
    savePreference,
    setMemberPreferences,
    verifyMemberPreferences,
} from './accessibility.mjs';
import {
    choose,
    copy,
    currentLanguage,
    languages,
    selectLanguage,
    switcher,
} from './language.mjs';
import { inspectLocalized, layoutChecks } from './layout.mjs';

const input = (page, name) => page.locator(`input[name="${name}"]`);
const button = (page, name) => page.getByRole('button', { name, exact: true });
const submit = (page, field) =>
    page
        .locator('form')
        .filter({ has: input(page, field) })
        .locator('[type=submit]')
        .click();

async function arrived(page, path, locale) {
    await page.waitForURL(path);
    await page.locator('h1').first().waitFor();
    await currentLanguage(page, locale);
}

async function heading(page, title) {
    await page
        .getByRole('heading', { level: 1, name: title, exact: true })
        .waitFor();
    await page.waitForFunction((text) => document.title.includes(text), title);
}

function required(locale, field) {
    const { validation } = copy[locale];
    return validation.required.replace(
        ':attribute',
        validation.attributes[field],
    );
}

function missingFields(locale) {
    return {
        name: required(locale, 'name'),
        mobile: copy[locale].auth.mobile,
        password: required(locale, 'password'),
    };
}

async function fieldErrors(page, expected) {
    for (const [field, message] of Object.entries(expected)) {
        const error = page.locator(`#${field}-error[role=alert]`);
        await error.filter({ hasText: message }).waitFor();
        assert.equal(await error.innerText(), message);
        const control = input(page, field);
        assert.equal(await control.getAttribute('aria-invalid'), 'true');
        assert.ok(
            (await control.getAttribute('aria-describedby'))
                .split(' ')
                .includes(field + '-error'),
        );
    }
}

async function rejectedRegistration(page, locale, expected, secrets = []) {
    const [response] = await Promise.all([
        page.waitForResponse(
            (r) =>
                new URL(r.url()).pathname === '/register' &&
                r.request().method() === 'GET' &&
                r.headers()['x-inertia'] === 'true',
        ),
        submit(page, 'name'),
    ]);
    const { props } = await response.json();
    assert.equal(props.locale, locale);
    assert.deepEqual(props.errors, expected);
    assert.ok(
        secrets.every((secret) => !JSON.stringify(props).includes(secret)),
    );
    await fieldErrors(page, expected);
    assert.equal(
        await page.getByRole('alert').count(),
        Object.keys(expected).length,
    );
}

async function privateValues(page, ...secrets) {
    const stored = await page.evaluate(() =>
        JSON.stringify([
            location.href,
            localStorage,
            sessionStorage,
            history.state,
        ]),
    );
    const cookies = await page.context().cookies();
    for (const secret of secrets) {
        assert.ok(
            !stored.includes(secret) &&
                !cookies.some(({ value }) => value.includes(secret)),
            'A private value was retained by the browser',
        );
    }
}

async function register(page, locale, member, dir) {
    const { access, auth, validation } = copy[locale];
    await page.goto('/register?source=browser');
    await heading(page, access.join);
    await button(page, access.googleContinue).waitFor();
    await button(page, access.showPassword).first().waitFor();
    await page.getByLabel(access.name, { exact: true }).waitFor();
    await rejectedRegistration(page, locale, missingFields(locale));
    await page.locator('#name:focus').waitFor();
    await inspectLocalized(page, locale, 'register', dir);

    if (locale === 'en') {
        for (const next of ['am', 'om', 'ti', 'so', 'aa', 'en']) {
            await selectLanguage(page, next, { keyboard: true });
            await heading(page, copy[next].access.join);
            await fieldErrors(page, missingFields(next));
            await button(page, copy[next].access.showPassword)
                .first()
                .waitFor();
        }
    }

    const fill = (field, value) => input(page, field).fill(value);
    const short = member.password.slice(-7);
    await fill('name', member.name);
    await fill('mobile', '012');
    await fill('password', short);
    await fill('password_confirmation', short);
    const hint = page.locator('#password-hint');
    for (const message of [
        access.passwordWeak,
        access.passwordMinimum.replace(':min', '8'),
        access.passwordUpper,
        access.passwordLower,
        access.passwordNumber,
        access.passwordSymbol,
        access.requirementMissing,
    ]) {
        assert.ok((await hint.textContent()).includes(message));
    }
    await rejectedRegistration(
        page,
        locale,
        {
            mobile: auth.mobile,
            password: validation.min.string
                .replace(':attribute', validation.attributes.password)
                .replace(':min', '8'),
        },
        [short],
    );

    await fill('mobile', member.mobile);
    await fill('password', member.password);
    await page
        .locator('#password_confirmation-hint')
        .filter({ hasText: access.passwordMismatch })
        .waitFor();
    await rejectedRegistration(
        page,
        locale,
        { password: validation.confirmed },
        [short, member.password],
    );
    const other = locale === 'en' ? 'am' : 'en';
    await selectLanguage(page, other);
    await fieldErrors(page, { password: copy[other].validation.confirmed });
    assert.ok(
        (await hint.innerText()).includes(
            copy[other].access.passwordVeryStrong,
        ),
    );
    await privateValues(page, member.password, short);
    await selectLanguage(page, locale);
    assert.ok((await input(page, 'name').inputValue()) === member.name);
    assert.ok((await input(page, 'mobile').inputValue()) === member.mobile);
    await fill('password_confirmation', member.password);
    await page
        .locator('#password_confirmation-hint')
        .filter({ hasText: access.passwordMatch })
        .waitFor();
    await submit(page, 'name');
}

// There is no public route for creating pre-migration, email-only accounts.
function seedLegacyMembers(freshPassword) {
    const passwords = Object.fromEntries(
        Object.keys(languages).map((locale) => [locale, freshPassword()]),
    );
    execFileSync(
        'php',
        ['artisan', 'test', 'tests/Browser/LegacyMembersTest.php'],
        {
            env: {
                ...process.env,
                APP_ENV: 'testing',
                SMS_CATCHER_ENABLED: 'false',
                BROWSER_LEGACY_PASSWORDS: JSON.stringify(passwords),
            },
            stdio: 'pipe',
            timeout: 45000,
        },
    );
    return passwords;
}

async function enrolLegacy(page, locale, password, mobile, deliverCode) {
    await page.goto('/enrol-mobile');
    await heading(page, copy[locale].access.legacy);
    await inspectLocalized(page, locale, 'legacy');
    await input(page, 'email').fill(`legacy-${locale}@example.test`);
    await input(page, 'password').fill(password);
    await input(page, 'mobile').fill(mobile);
    await submit(page, 'mobile');
    await verify(page, locale, mobile, 'legacy', deliverCode);
    await privateValues(page, password);
    assert.ok(
        (await page.locator('h1').innerText()) === 'Legacy Member ' + locale,
    );
    if (locale === 'en') await checkGuestDefaults(page, locale);
    await logout(page, locale);
}

async function verify(page, locale, mobile, purpose, deliverCode) {
    const { access } = copy[locale];
    const recovery = purpose === 'recovery';
    await arrived(page, '/verify-mobile', locale);
    await heading(page, recovery ? access.verifyRecovery : access.verifyMobile);
    await page.getByLabel(access.smsCode, { exact: true }).waitFor();
    const masked = '+251 ••• •• ' + mobile.slice(-4);
    const instruction = recovery ? access.recoveryHint : access.verifyHint;
    const rendered = await page.locator('h1 + p').innerText();
    assert.ok(
        rendered.replace(/[\u2068\u2069]/g, '') ===
            instruction.replace(':mobile', masked),
    );
    await inspectLocalized(page, locale, purpose + '-verify');

    // The queued message must retain the language used at request time.
    const other = locale === 'en' ? 'om' : 'en';
    if (purpose === 'registration') await selectLanguage(page, other);
    const code = await deliverCode(mobile, purpose, locale);
    if (purpose === 'registration') {
        await heading(page, copy[other].access.verifyMobile);
        await selectLanguage(page, locale);
    }
    const field = input(page, 'code');
    if (purpose === 'registration') {
        await page.emulateMedia({ forcedColors: 'active' });
        await field.focus();
        await page.keyboard.press('ArrowRight');
        await page.locator('.otp-active').first().waitFor();
        assert.ok(
            await page
                .locator('.otp-active')
                .first()
                .evaluate((el) => {
                    const style = getComputedStyle(el);
                    return (
                        parseFloat(style.outlineWidth) >= 1 &&
                        style.outlineStyle !== 'none'
                    );
                }),
            'OTP focus remains visible in forced colours',
        );
        await page.emulateMedia({ forcedColors: 'none' });
    }
    if (recovery) {
        const wrong = (code[0] === '0' ? '1' : '0') + code.slice(1);
        await field.fill(wrong);
        await submit(page, 'code');
        await fieldErrors(page, { code: copy[locale].mobile.recovery });
        await selectLanguage(page, other);
        await fieldErrors(page, { code: copy[other].mobile.recovery });
        await selectLanguage(page, locale);
        await privateValues(page, wrong);
    }
    await field.clear();
    await field.fill(code);
    assert.ok((await field.inputValue()) === code);
    await privateValues(page, code);
    await submit(page, 'code');
    await arrived(
        page,
        {
            registration: '/dashboard',
            legacy: '/dashboard',
            recovery: '/reset-password',
            change: '/settings/profile',
        }[purpose],
        locale,
    );
    await privateValues(page, code);
}

async function logout(page, locale) {
    await button(page, copy[locale].common.menu).click();
    await page.locator('[data-test=logout-button]').click();
    await arrived(page, '/', locale);
    await page
        .getByText(copy[locale].published.description, { exact: true })
        .waitFor();
    // The next full navigation can cancel the public font after the text paints.
    await page.evaluate(async () => {
        await document.fonts.load('16px Outfit');
        await document.fonts.ready;
    });
}

async function login(page, locale, member, invalidFirst = false) {
    const { access, auth } = copy[locale];
    await heading(page, access.welcome);
    await input(page, 'mobile').fill(member.mobile);
    if (invalidFirst) {
        await input(page, 'password').fill(member.password + '!');
        await submit(page, 'mobile');
        await fieldErrors(page, { mobile: auth.failed });
        assert.equal(await input(page, 'password').inputValue(), '');
    }
    await input(page, 'password').fill(member.password);
    await submit(page, 'mobile');
    await arrived(page, '/dashboard', locale);
    assert.ok((await page.locator('h1').innerText()) === member.name);
    await privateValues(page, member.password);
}

async function account(page, locale, member) {
    const { access, account, common } = copy[locale];
    await page.goto('/settings/profile');
    await currentLanguage(page, locale);
    await page
        .getByRole('heading', { level: 1, name: common.settings })
        .waitFor();
    await page.waitForFunction(
        (text) => document.title.includes(text),
        common.profile,
    );
    await button(page, account.save).waitFor();
    await inspectLocalized(page, locale, 'profile');
    if (locale === 'en') {
        // Independent Inertia forms keep their errors when a sibling submits.
        await input(page, 'name').fill('');
        await submit(page, 'name');
        await fieldErrors(page, { name: required('en', 'name') });
        await page.locator('#name:focus').waitFor();
        await input(page, 'mobile').fill('012');
        await submit(page, 'mobile');
        await fieldErrors(page, {
            name: required('en', 'name'),
            mobile: copy.en.auth.mobile,
        });
        await page.locator('#mobile:focus').waitFor();
        await selectLanguage(page, 'am');
        await fieldErrors(page, {
            name: required('am', 'name'),
            mobile: copy.am.auth.mobile,
        });
        await selectLanguage(page, 'en');
    }
    await page.goto('/settings/security');
    if (page.url().endsWith('/confirm-password')) {
        await heading(page, access.confirmIdentity);
        await inspectLocalized(page, locale, 'confirm-password');
        await input(page, 'password').fill(member.password);
        await submit(page, 'password');
    }
    await arrived(page, '/settings/security', locale);
    for (const label of [
        account.googleConnect,
        account.updatePassword,
        account.enable,
        account.addPasskey,
    ]) {
        await button(page, label).waitFor();
    }
    await button(page, account.addPasskey).click();
    await page.locator('#passkey-name').waitFor();
    await inspectLocalized(page, locale, 'security');
    await page.goto('/settings/appearance');
    await currentLanguage(page, locale);
    assert.equal(await page.getByTestId('language-switcher').count(), 2);
    await inspectLocalized(page, locale, 'appearance');
    if (locale === 'en') {
        const otherTab = await page.context().newPage();
        await otherTab.goto('/dashboard');
        await currentLanguage(otherTab, 'en');
        for (const next of ['aa', 'en']) {
            await page.getByTestId('language-switcher').nth(1).click();
            await page.locator('[data-locale="' + next + '"]').click();
            await page
                .getByRole('menuitemradio')
                .first()
                .waitFor({ state: 'detached' });
            await currentLanguage(page, next);
            await currentLanguage(otherTab, next);
        }
        await otherTab.close();
    }
    await savePreference(page, () => button(page, common.dark).click(), {
        appearance: 'dark',
    });
    await page.locator('html.dark').waitFor();
    await page.reload();
    await page.locator('html.dark').waitFor();
    await currentLanguage(page, locale);
    await savePreference(page, () => button(page, common.system).click(), {
        appearance: 'system',
    });
    await page.locator('html:not(.dark)').waitFor();
}

async function navigation(page) {
    // A malformed preference response must not strand the user in the new locale.
    await page.route(
        '**/language',
        (route) =>
            route.fulfill({
                json: {
                    locale: 'om',
                    messages: { language: copy.om.common.language },
                },
            }),
        {
            times: 1,
        },
    );
    await choose(page, 'om');
    await page
        .getByText(copy.en.common.languageFailed, { exact: true })
        .first()
        .waitFor();
    await currentLanguage(page, 'en');
    const held = Promise.withResolvers();
    await page.route(
        '**/language',
        async (route) => {
            const response = await route.fetch();
            await held.promise;
            await route.fulfill({ response });
        },
        { times: 1 },
    );
    const saved = page.waitForResponse(
        (r) =>
            new URL(r.url()).pathname === '/language' &&
            r.request().postDataJSON().locale === 'ti',
    );
    try {
        await choose(page, 'am');
        await choose(page, 'ti');
    } finally {
        held.resolve();
    }
    assert.ok((await saved).ok());
    await currentLanguage(page, 'ti');
    await page.reload();
    await currentLanguage(page, 'ti');
    await page.locator('a[href$="/login"]:visible').first().click();
    await arrived(page, '/login', 'ti');
    await selectLanguage(page, 'om');
    // URL changes precede Inertia rendering. Both screens have an h1 and a language switcher.
    async function traverseHistory() {
        await page.goBack();
        await page
            .getByText(copy.om.published.description, { exact: true })
            .waitFor();
        await arrived(page, '/', 'om');
        await page.goForward();
        await heading(page, copy.om.access.welcome);
        await arrived(page, '/login', 'om');
    }
    await traverseHistory();
    await page.reload();
    await currentLanguage(page, 'om');
    await traverseHistory();
    await selectLanguage(page, 'en');
    await page.goto('/');
    await currentLanguage(page, 'en');
}

async function isolation(first, second) {
    const check = async ({ page, member }, other, locale, field) => {
        await selectLanguage(page, locale);
        await page.reload();
        await currentLanguage(page, locale);
        assert.ok((await input(page, 'name').inputValue()) === member.name);
        assert.ok(!(await page.content()).includes(other.name));
        if (field === 'name') {
            await input(page, field).fill('');
            await submit(page, field);
            await fieldErrors(page, { name: required(locale, 'name') });
        } else {
            await input(page, field).fill('012');
            await submit(page, field);
            await fieldErrors(page, { mobile: copy[locale].auth.mobile });
        }
        await currentLanguage(page, locale);
    };
    await Promise.all([
        check(first, second.member, 'so', 'name'),
        check(second, first.member, 'aa', 'mobile'),
    ]);
    await first.page.reload();
    await second.page.reload();
    await currentLanguage(first.page, 'so');
    await currentLanguage(second.page, 'aa');
}

export async function checkLocalization({
    browser,
    base,
    dir,
    artisan,
    deliverCode,
    cancelGoogleSignIn,
    freshPassword,
    number,
}) {
    const members = [];
    const errors = [];
    const legacy = seedLegacyMembers(freshPassword);
    for (const locale of Object.keys(languages)) {
        // All malformed numbers share a single rate bucket. Reset only between
        // independent scenarios on the runner's guarded temporary database.
        assert.equal(process.env.CACHE_STORE, 'database');
        assert.equal(process.env.DB_CACHE_CONNECTION, 'pgsql');
        artisan('cache:clear', 'database');
        const context = await browser.newContext({
            baseURL: base,
            locale: 'en-US',
            reducedMotion: 'reduce',
        });
        const page = await context.newPage();
        page.setDefaultTimeout(10000);
        page.setDefaultNavigationTimeout(30000);
        const writes = [];
        const member = {
            name: 'Browser Member ' + locale,
            password: freshPassword(),
            mobile: number('09'),
        };
        const { access, common, auth, errors: errorPage } = copy[locale];
        page.on('pageerror', (error) => errors.push([locale, error.name]));
        page.on('console', (msg) => {
            if (['error', 'warning'].includes(msg.type()))
                errors.push([locale, msg.type()]);
        });
        page.on('requestfailed', (request) => {
            const incident = [
                locale,
                new URL(page.url()).pathname,
                request.resourceType(),
                new URL(request.url()).pathname,
                request.failure()?.errorText,
                writes.length,
            ];
            console.error('Request failed', incident);
            errors.push(incident);
        });
        page.on('request', (request) => {
            if (request.method() !== 'GET')
                writes.push(new URL(request.url()).pathname);
        });
        page.on('response', (response) => {
            if (response.status() >= 400)
                errors.push([
                    locale,
                    response.status(),
                    new URL(response.url()).pathname,
                ]);
        });
        console.log('Checking localized journeys', locale);
        await page.goto('/');
        await currentLanguage(page, 'en');
        if (locale === 'en') {
            await switcher(page).click();
            await page.getByRole('menuitemradio').first().waitFor();
            await page.mouse.click(5, 500);
            await page
                .getByRole('menuitemradio')
                .first()
                .waitFor({ state: 'hidden' });
            await navigation(page);
            assert.deepEqual(writes, Array(5).fill('/language'));
            await selectLanguage(page, 'am');
        }
        await selectLanguage(page, locale, { keyboard: true });
        await page.reload();
        await currentLanguage(page, locale);
        await page
            .getByText(copy[locale].published.description, { exact: true })
            .waitFor();
        await inspectLocalized(page, locale, 'welcome');
        const missing = await context.newPage();
        assert.equal(
            (await missing.goto('/missing-language-test')).status(),
            404,
        );
        assert.equal(
            await missing.locator('html').getAttribute('lang'),
            locale,
        );
        await missing
            .getByRole('heading', { level: 1, name: errorPage.missing })
            .waitFor();
        await missing.getByRole('link', { name: errorPage.home }).waitFor();
        await inspectLocalized(missing, locale, '404');
        await missing.close();
        await cancelGoogleSignIn(context, locale);
        await register(page, locale, member, dir);
        await verify(page, locale, member.mobile, 'registration', deliverCode);
        for (const hint of [common.profileHint, common.securityHint]) {
            await page.getByText(hint, { exact: true }).waitFor();
        }
        await inspectLocalized(page, locale, 'dashboard');
        if (locale === 'en') await setMemberPreferences(page, locale);
        await logout(page, locale);
        if (locale === 'en') await checkGuestDefaults(page);
        await enrolLegacy(
            page,
            locale,
            legacy[locale],
            number('07'),
            deliverCode,
        );
        await page.goto('/login');
        await currentLanguage(page, locale);
        await inspectLocalized(page, locale, 'login');
        await login(page, locale, member, true);
        if (locale === 'en') await verifyMemberPreferences(page, locale);
        await account(page, locale, member);
        await logout(page, locale);
        await page.goto('/forgot-password');
        await heading(page, access.forgot);
        await inspectLocalized(page, locale, 'forgot');
        await input(page, 'mobile').fill(member.mobile);
        await submit(page, 'mobile');
        await verify(page, locale, member.mobile, 'recovery', deliverCode);
        await heading(page, access.reset);
        await inspectLocalized(page, locale, 'reset');
        member.password = freshPassword();
        await input(page, 'password').fill(member.password);
        await input(page, 'password_confirmation').fill(member.password);
        await submit(page, 'password');
        await arrived(page, '/login', locale);
        await page
            .getByRole('status')
            .filter({ hasText: auth.reset })
            .first()
            .waitFor();
        await login(page, locale, member);

        await page.goto('/settings/profile');
        member.mobile = number('07');
        await input(page, 'mobile').fill(member.mobile);
        await input(page, 'current_password').fill(member.password);
        await submit(page, 'mobile');
        await verify(page, locale, member.mobile, 'change', deliverCode);
        await page.getByText(auth.changed, { exact: true }).first().waitFor();
        assert.deepEqual(
            writes.filter((path) => path !== '/language'),
            [
                '/register',
                '/register',
                '/register',
                '/register',
                '/verify-mobile',
                ...(locale === 'en' ? ['/preferences', '/preferences'] : []),
                '/logout',
                '/enrol-mobile',
                '/verify-mobile',
                '/logout',
                '/login',
                '/login',
                ...(locale === 'en' ? ['/preferences'] : []),
                ...(locale === 'en'
                    ? ['/settings/profile', '/settings/mobile']
                    : []),
                ...(writes.includes('/user/confirm-password')
                    ? ['/user/confirm-password']
                    : []),
                '/preferences',
                '/preferences',
                '/logout',
                '/forgot-password',
                '/verify-mobile',
                '/verify-mobile',
                '/reset-password',
                '/login',
                '/settings/mobile',
                '/verify-mobile',
            ],
        );
        if (errors.length) console.error('Unexpected browser events', errors);
        assert.deepEqual(errors, []);
        members.push({ page, member });
        console.log('Passed localized journeys', locale);
    }
    await isolation(members[0], members[1]);
    for (const { page } of members) await page.context().close();
    if (errors.length) console.error('Unexpected browser events', errors);
    assert.deepEqual(errors, []);
    console.log(
        'Independent signed-in language and validation contexts passed',
    );
    console.log('Localized layouts', layoutChecks);
}
