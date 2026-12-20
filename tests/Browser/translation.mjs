import assert from 'node:assert/strict';
import { join } from 'node:path';
import {
    copy,
    currentLanguage,
    selectLanguage as changeLanguage,
} from './language.mjs';
import { checkReflow, inspectLocalized, layoutChecks } from './layout.mjs';

export async function checkTranslations({ page, artisan, dir }) {
    artisan('translations:demo');
    const initialChecks = { ...layoutChecks };
    await page.setViewportSize({ width: 1440, height: 1024 });
    const articles = page.locator('main article');
    const article = (i) => articles.nth(i);
    const ready = async (locale) => {
        const needed = ['en', 'am', 'om', 'so'].filter(
            (lang) => lang !== locale,
        ).length;
        const translated = page.locator('main article[data-status=ready]');
        const state = await page.waitForFunction(
            (n) =>
                Array.from(
                    document.querySelectorAll(
                        'article[data-status=pending],article[data-status=ready]',
                    ),
                ).length === n,
            needed,
        );
        await state.dispose();
        // Drain only once the server has accepted every necessary request.
        await page.waitForFunction(
            () => document.querySelectorAll('article').length === 4,
        );
        const start = Date.now();
        while (
            (await translated.count()) !== needed &&
            Date.now() - start < 10000
        ) {
            artisan(
                'queue:work',
                'database',
                '--stop-when-empty',
                '--sleep=0',
                '--max-time=5',
            );
            if (await page.locator('article[data-status=failed]').count())
                throw new Error('Fixture translation failed: ' + locale);
            await page.waitForTimeout(350);
        }
        assert.equal(await translated.count(), needed);
        assert.equal(await page.getByRole('dialog').count(), 0);
        assert.equal(
            await page
                .locator('main article[data-provider=simulation]')
                .count(),
            needed,
        );
        for (const item of await translated.all()) {
            assert.ok(
                (await item.getByRole('status').innerText()).includes(
                    copy[locale].ai.translationSimulated,
                ),
            );
        }
        for (let i = 0; i < 4; i++) {
            assert.equal(
                await article(i).locator('p[lang]').getAttribute('lang'),
                locale,
            );
        }
    };
    const usage = () =>
        JSON.parse(artisan('ai:usage', '--json').toString())
            .filter((r) => r.feature === 'translation')
            .reduce((n, r) => n + Number(r.calls), 0);
    await page.goto('/translation-demo');
    await currentLanguage(page, 'en');
    const translationSources = await page
        .locator('script[data-page=app]')
        .evaluate((el) => JSON.parse(el.textContent).props.items);
    assert.equal(translationSources.length, 4);
    const selectLanguage = (target, locale) =>
        changeLanguage(target, locale, { translationSources });
    await ready('en');
    await inspectLocalized(page, 'en', 'translation', dir);
    await page.setViewportSize({ width: 320, height: 812 });
    await page.evaluate(() => {
        const root = document.documentElement;
        root.style.fontSize = '200%';
        root.dataset.textSize = '200';
        root.dataset.contrast = 'true';
    });
    await checkReflow(page, 'en', 'enlarged translation');
    await page.screenshot({
        path: join(dir, 'enlarged-translation.png'),
        animations: 'disabled',
    });
    await page.evaluate(() => {
        const root = document.documentElement;
        root.style.fontSize = '100%';
        root.dataset.textSize = '100';
        root.dataset.contrast = 'false';
    });
    await page.setViewportSize({ width: 1440, height: 1024 });
    const original = await article(0).locator('p[lang]').innerText();
    assert.match(original, /Hana.*250 ETB/);
    assert.match(await article(1).locator('p[lang]').innerText(), /[a-z]/i);
    for (const locale of ['am', 'om', 'ti', 'so', 'aa']) {
        await selectLanguage(page, locale);
        await ready(locale);
        await inspectLocalized(page, locale, 'translation', dir);
        if (locale === 'am') {
            const translated = await article(0).locator('p[lang]').innerText();
            assert.match(translated, /\p{Script=Ethiopic}/u);
            assert.match(translated, /250/);
            assert.match(translated, /Hana/);
            assert.match(translated, /ETB/);
            await article(0)
                .getByRole('button', { name: copy.am.ai.showOriginal })
                .press('Enter');
            assert.equal(
                await article(0).locator('p[lang]').getAttribute('lang'),
                'en',
            );
            assert.equal(
                await article(0).locator('p[lang]').innerText(),
                original,
            );
            await article(0)
                .getByRole('button', { name: copy.am.ai.showTranslation })
                .press('Enter');
            assert.equal(
                await article(0).locator('p[lang]').innerText(),
                translated,
            );
            await page.screenshot({
                path: join(dir, 'translation-am.png'),
                animations: 'disabled',
            });
        }
    }
    const before = usage();
    assert.equal(before, 20);
    await page.reload();
    await ready('aa');
    assert.equal(await page.locator('article[data-cached=true]').count(), 4);
    assert.ok(
        (await article(0).getByRole('status').innerText()).includes(
            copy.aa.ai.translationCached,
        ),
    );
    assert.equal(usage(), before);
    // Hold an older response across a real language switch.
    const late = Promise.withResolvers();
    const started = Promise.withResolvers();
    await page.route(
        '**/translations/*',
        async (route) => {
            const response = await route.fetch();
            started.resolve();
            await late.promise;
            await route.fulfill({ response }).catch(() => {});
        },
        { times: 1 },
    );
    await selectLanguage(page, 'am');
    await started.promise;
    await selectLanguage(page, 'om');
    late.resolve();
    await ready('om');
    assert.equal(
        await page.locator('article[data-status=ready] p[lang=am]').count(),
        0,
    );
    assert.equal(usage(), before);
    await page.unroute('**/translations/*');
    await page.route(
        '**/translations/*',
        async (route) => {
            const response = await route.fetch();
            await route.fulfill({
                response,
                json: {
                    ...(await response.json()),
                    status: 'failed',
                    text: null,
                    origin: null,
                },
            });
        },
        { times: 1 },
    );
    await selectLanguage(page, 'ti');
    const failed = page.locator('article[data-status=failed]');
    await failed.first().waitFor();
    assert.ok((await failed.first().locator('p[lang]').innerText()).length > 0);
    await failed
        .first()
        .getByRole('button', { name: copy.ti.common.retry })
        .click();
    await ready('ti');
    await page.setViewportSize({ width: 320, height: 812 });
    assert.ok(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
        ),
    );
    console.log(
        'Translation demo passed across six languages, 20 generations, cache, stale response, failure and retry',
        Object.fromEntries(
            Object.entries(layoutChecks).map(([key, value]) => [
                key,
                value - initialChecks[key],
            ]),
        ),
    );
}
