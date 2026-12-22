import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';

// These are the approved choices in display order. Read the expected copy from
// disk independently of the catalog delivered to this browser.
export const languages = {
    en: 'English',
    am: 'አማርኛ',
    om: 'Afaan Oromoo',
    ti: 'ትግርኛ',
    so: 'Soomaali',
    aa: 'Qafar af',
};
export const copy = JSON.parse(
    execFileSync(
        'php',
        [
            '-r',
            `foreach (array_slice($argv, 1) as $locale) {
            $messages[$locale]['published'] = require "database/data/site/$locale.php";
            foreach (['common','access','account','ai','workspace','privilege','governance','calendar','notifications','support','photo','cms','branding','publishing','commission','profiles','verification','participation','discovery','market','search','work','requests','offers','marketplace','agreements','commercial','bookings','communication','groups','family','observation','site','auth','validation','google','mobile','sms','errors'] as $group) {
                $messages[$locale][$group] = require "lang/$locale/$group.php";
            }
        }
        echo json_encode($messages, JSON_THROW_ON_ERROR);`,
            ...Object.keys(languages),
        ],
        { encoding: 'utf8' },
    ),
);

export const switcher = (page) => page.getByTestId('language-switcher').first();
const options = (page) => page.getByRole('menuitemradio');

export async function currentLanguage(page, locale) {
    await page.locator(`html[lang="${locale}"]`).waitFor();
    await switcher(page).filter({ hasText: languages[locale] }).waitFor();
    const label = await switcher(page).getAttribute('aria-label');
    assert.ok(
        label?.includes(copy[locale].common.language) &&
            label.includes(languages[locale]),
        'Language control has a localized accessible name and current choice',
    );
}

export async function checkMenu(page, locale) {
    const button = switcher(page);
    await button.focus();
    await button.press('Enter');
    const items = options(page);
    await items.first().waitFor();
    assert.equal(
        await page.getByRole('menu').getAttribute('aria-label'),
        copy[locale].common.chooseLanguage,
    );
    await page.evaluate(async () => {
        await document.fonts.ready;
        await new Promise((resolve) =>
            requestAnimationFrame(() => requestAnimationFrame(resolve)),
        );
    });
    const choices = await items.evaluateAll((elements) =>
        elements.map((el) => {
            const box = el.getBoundingClientRect();
            return {
                locale: el.dataset.locale,
                name: el.innerText.trim(),
                language: el.lang || el.querySelector('[lang]')?.lang,
                checked: el.getAttribute('aria-checked') === 'true',
                visible:
                    box.left >= 0 &&
                    box.right <= innerWidth &&
                    box.top >= 0 &&
                    box.bottom <= innerHeight &&
                    box.height >= 40 &&
                    el.scrollWidth <= el.clientWidth + 1,
            };
        }),
    );
    assert.deepEqual(
        choices,
        Object.entries(languages).map(([code, name]) => ({
            locale: code,
            name,
            language: code,
            checked: code === locale,
            visible: true,
        })),
    );
    await page.keyboard.press('Escape');
    await items.first().waitFor({ state: 'hidden' });
    await page.locator('[data-testid="language-switcher"]:focus').waitFor();
}

export async function choose(page, locale, keyboard = false) {
    const button = switcher(page);
    if (!keyboard) {
        await button.click();
        await page
            .getByRole('menuitemradio', {
                name: languages[locale],
                exact: true,
            })
            .click();
        await options(page).first().waitFor({ state: 'detached' });
        return;
    }
    await button.focus();
    await button.press('Enter');
    await options(page).first().waitFor();
    await page.locator('[role=menuitemradio]:focus').waitFor();
    await page.keyboard.press('Home');
    await page.locator('[data-locale="en"]:focus').waitFor();
    const codes = Object.keys(languages);
    for (const candidate of codes.slice(1, codes.indexOf(locale) + 1)) {
        await page.keyboard.press('ArrowDown');
        await page.locator(`[data-locale="${candidate}"]:focus`).waitFor();
    }
    await page.keyboard.press('Enter');
    await options(page).first().waitFor({ state: 'detached' });
    await page.locator('[data-testid="language-switcher"]:focus').waitFor();
}

const switches = [];

export function switchTimings() {
    const times = switches.toSorted((a, b) => a - b);
    return {
        samples: times.length,
        medianMs: times[Math.floor(times.length / 2)],
        p95Ms: times[Math.ceil(times.length * 0.95) - 1],
    };
}

export async function selectLanguage(
    page,
    locale,
    { keyboard = false, offline = false, translationSources = [] } = {},
) {
    const url = page.url();
    const started = await page.evaluate(() => performance.timeOrigin);
    const writes = [];
    const translations = [];
    let start;
    const record = (request) => {
        if (new URL(request.url()).pathname === '/language')
            start = performance.now();
        if (request.method() === 'GET') return;
        const path = new URL(request.url()).pathname;
        // Visible simulated passages can request their next language before
        // the language menu finishes returning focus. Verify those separately.
        // Private history uses POST so its payload stays out of Inertia and URLs.
        // A live signal can trigger a read while the language menu is open.
        if (
            request.method() === 'POST' &&
            new URL(url).pathname.startsWith('/messages')
        ) {
            if (path === '/messages/listing' || path === '/messages/contexts') {
                const body = request.postDataJSON();
                assert.deepEqual(Object.keys(body), ['page']);
                assert.ok(Number.isInteger(body.page) && body.page > 0);
                return;
            }
            if (path === new URL(url).pathname + '/history') {
                const body = request.postDataJSON();
                assert.ok(
                    Object.keys(body).every(
                        (key) =>
                            ['before', 'after'].includes(key) &&
                            /^[0-9]+$/u.test(body[key]),
                    ),
                );
                return;
            }
        }
        const source = translationSources.find(
            (item) => path === '/translations/' + item.id,
        );
        if (source) translations.push({ request, source });
        else writes.push(path);
    };
    page.on('request', record);
    try {
        const [response] = await Promise.all([
            offline
                ? null
                : page.waitForResponse(
                      (r) =>
                          r.request().method() === 'POST' &&
                          new URL(r.url()).pathname === '/language',
                      // Include opening and traversing the menu before the POST.
                      { timeout: 30000 },
                  ),
            choose(page, locale, keyboard),
        ]);
        if (response) {
            assert.ok(response.ok());
            assert.deepEqual(response.request().postDataJSON(), { locale });
            assert.equal(response.headers()['content-language'], locale);
            assert.ok(response.headers()['cache-control'].includes('no-store'));
            const catalog = await response.json();
            assert.equal(catalog.locale, locale);
            const ai = { ...copy[locale].ai };
            const communication = { ...copy[locale].communication };
            delete communication.msgHelp;
            delete communication.msgRefuse;
            delete ai.bkHelpBoundary;
            delete ai.bkHelpReserved;
            delete ai.bkHelpExpiry;
            delete ai.bkHelpWindow;
            delete ai.agHelpBoundary;
            delete ai.agHelpChoose;
            delete ai.aiPublishingGuide;
            delete ai.aiCommissionGuide;
            delete ai.aiParticipationQuestion;
            delete ai.aiMemberOnly;
            delete ai.aiFamilyGuide;
            delete ai.aiGroupGuide;
            delete ai.aiGroupAuthority;
            delete ai.aiObservationGuide;
            delete ai.aiConcernGuide;
            delete ai.aiParticipationRefusal;
            delete ai.aiSearchQuestion;
            delete ai.aiSearchEmpty;
            delete ai.aiSearchMatches;
            delete ai.aiSearchWhy;
            delete ai.aiSearchCompare;
            delete ai.aiSearchPrivate;
            delete ai.aiSearchSaved;
            const marketplace = { ...copy[locale].marketplace };
            for (const key of [
                'jobsBoundary',
                'jobsUnits',
                'jobsSchedule',
                'jobsDraft',
                'jobsReview',
                'jobsEligibility',
            ])
                delete marketplace[key];
            assert.deepEqual(catalog.messages, {
                ...copy[locale].common,
                ...copy[locale].access,
                ...copy[locale].account,
                ...ai,
                ...copy[locale].workspace,
                ...copy[locale].governance,
                ...copy[locale].privilege,
                ...copy[locale].calendar,
                ...copy[locale].notifications,
                ...copy[locale].support,
                ...copy[locale].photo,
                ...copy[locale].site,
                ...copy[locale].publishing,
                ...copy[locale].commission,
                ...copy[locale].profiles,
                ...copy[locale].verification,
                ...copy[locale].cms,
                ...copy[locale].branding,
                ...copy[locale].participation,
                ...copy[locale].family,
                ...copy[locale].groups,
                ...copy[locale].observation,
                ...copy[locale].discovery,
                ...copy[locale].market,
                ...copy[locale].search,
                ...copy[locale].work,
                ...copy[locale].requests,
                ...copy[locale].offers,
                ...marketplace,
                ...copy[locale].agreements,
                ...copy[locale].commercial,
                ...copy[locale].bookings,
                ...communication,
            });
            const announcement = copy[locale].common.languageSaved.replace(
                ':language',
                languages[locale],
            );
            await page
                .locator('[aria-live=polite]')
                .filter({ hasText: announcement })
                .first()
                .waitFor({ state: 'attached' });
        }
        await currentLanguage(page, locale);
        if (start) switches.push(Math.round(performance.now() - start));
        assert.equal(page.url(), url);
        assert.equal(
            await page.evaluate(() => performance.timeOrigin),
            started,
        );
        assert.deepEqual(writes, offline ? [] : ['/language']);
        const seen = new Set();
        for (const { request, source } of translations) {
            assert.equal(new URL(url).pathname, '/translation-demo');
            assert.equal(process.env.AI_FAKE, 'true');
            assert.equal(request.method(), 'POST');
            assert.notEqual(source.language, locale);
            assert.deepEqual(request.postDataJSON(), {
                locale,
                revision: source.revision,
            });
            assert.ok(!seen.has(source.id));
            seen.add(source.id);
        }
    } finally {
        page.off('request', record);
    }
}
