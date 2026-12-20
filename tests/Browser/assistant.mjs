import assert from 'node:assert/strict';
import { join } from 'node:path';
import {
    copy,
    currentLanguage,
    languages,
    selectLanguage,
} from './language.mjs';
import { checkReflow, widths } from './layout.mjs';

const control = (page, name) => page.getByTestId('assistant-' + name);
const panel = (page) => control(page, 'panel');
const input = (page) => page.locator('#assistant-input');
const replies = (page) => panel(page).locator('[data-speaker=assistant]');

// Chromium may discard streamed bodies before Network.getResponseBody runs.
// Observe a second reader in the browser and expose only protocol metadata.
function observeAssistantStreams() {
    const fetch = window.fetch.bind(window);
    async function inspect(stream) {
        const reader = stream.pipeThrough(new TextDecoderStream()).getReader();
        let deltas = 0;
        let complete = false;
        let pending = '';
        try {
            while (true) {
                const { value, done } = await reader.read();
                const lines = (pending + (value ?? '')).split('\n');
                pending = done ? '' : (lines.pop() ?? '');
                for (const line of lines) {
                    if (!line.trim()) continue;
                    const event = JSON.parse(line);
                    if (complete) return null;
                    if (event.type === 'delta' && event.text) deltas++;
                    else if (event.type === 'done') complete = true;
                    else return null;
                }
                if (done) return { deltas, complete };
            }
        } finally {
            await reader.cancel().catch(() => undefined);
        }
    }
    window.fetch = async (...args) => {
        const response = await fetch(...args);
        if (
            response.url === location.origin + '/assistant/messages' &&
            response.ok
        ) {
            window.assistantEvents = inspect(response.clone().body).catch(
                () => null,
            );
        }
        return response;
    };
}

async function open(page, locale = 'en') {
    const { ai } = copy[locale];
    const launcher = page.getByRole('button', { name: ai.aiOpen, exact: true });
    await launcher.focus();
    await launcher.press('Enter');
    await page.getByRole('dialog', { name: ai.aiTitle, exact: true }).waitFor();
    await input(page).waitFor();
    await panel(page).getByText(ai.aiMock, { exact: true }).waitFor();
    assert.ok(
        await panel(page).evaluate((el) => el.contains(document.activeElement)),
    );
    assert.equal(
        await panel(page)
            .getByRole('button', { name: '', exact: true })
            .count(),
        0,
    );
}

async function close(page) {
    await page.keyboard.press('Escape');
    await panel(page).waitFor({ state: 'detached' });
    await page.locator('[data-testid=assistant-open]:focus').waitFor();
}

async function ask(page, text, locale = 'en') {
    const before = await replies(page).count();
    await page.evaluate(() => {
        window.assistantEvents = null;
    });
    await input(page).fill(text);
    const [response] = await Promise.all([
        page.waitForResponse(
            (r) => new URL(r.url()).pathname === '/assistant/messages',
        ),
        input(page).press('Enter'),
    ]);
    const request = response.request();
    assert.ok(response.ok());
    assert.ok(request.headers()['x-ai-scope']);
    const body = request.postDataJSON();
    assert.deepEqual(Object.keys(body).sort(), [
        'conversation',
        'locale',
        'message',
        'page',
        'requestId',
    ]);
    assert.equal(body.locale, locale);
    assert.equal(body.page, new URL(page.url()).pathname);
    assert.ok(body.message === text);
    await page.waitForFunction(() => !!window.assistantEvents);
    const events = await page.evaluate(() => window.assistantEvents);
    assert.ok(events?.deltas > 0 && events.complete);
    await replies(page)
        .nth(before)
        .getByText(copy[locale].ai.aiSample, { exact: true })
        .waitFor();
    await panel(page)
        .getByRole('status')
        .filter({ hasText: copy[locale].ai.aiDone })
        .waitFor();
    return body.conversation;
}

async function assistantLanguages(browser, base, dir) {
    for (const locale of Object.keys(languages)) {
        const context = await browser.newContext({
            baseURL: base,
            viewport: { width: 320, height: 812 },
            reducedMotion: 'reduce',
        });
        const page = await context.newPage();
        await page.addInitScript(observeAssistantStreams);
        page.setDefaultTimeout(10000);
        try {
            await page.goto('/');
            await currentLanguage(page, 'en');
            if (locale !== 'en') await selectLanguage(page, locale);
            await open(page, locale);
            await input(page).fill('First line');
            await input(page).press('Shift+Enter');
            assert.equal(await input(page).inputValue(), 'First line\n');
            await input(page).clear();
            for (const colorScheme of ['dark', 'light']) {
                await page.emulateMedia({ colorScheme });
                await page
                    .locator(
                        colorScheme === 'dark'
                            ? 'html.dark'
                            : 'html:not(.dark)',
                    )
                    .waitFor();
                for (const width of widths) {
                    await page.setViewportSize({ width, height: 812 });
                    await checkReflow(
                        page,
                        locale,
                        'assistant ' + colorScheme + ' ' + width,
                    );
                    if (width === 320)
                        await page.screenshot({
                            path: join(
                                dir,
                                locale + '-assistant-' + colorScheme + '.png',
                            ),
                            animations: 'disabled',
                            mask: [input(page)],
                        });
                }
            }
            await page.setViewportSize({ width: 320, height: 812 });
            await page.evaluate(() => {
                const root = document.documentElement;
                root.style.fontSize = '200%';
                root.dataset.textSize = '200';
                root.dataset.spacing = 'true';
            });
            await checkReflow(page, locale, 'enlarged assistant');
            assert.ok(
                await panel(page).evaluate((el) => {
                    const title = el
                        .querySelector('#assistant-title')
                        .getBoundingClientRect();
                    const close = el
                        .querySelector(':scope > button:last-child')
                        .getBoundingClientRect();
                    return (
                        title.right < close.left &&
                        el.clientWidth === el.scrollWidth
                    );
                }),
                'The enlarged title and close control must fit side by side',
            );
            await page.evaluate(() => {
                const root = document.documentElement;
                root.style.fontSize = '100%';
                root.dataset.textSize = '100';
                root.dataset.spacing = 'false';
            });
            await page.setViewportSize({ width: 1536, height: 812 });
            await ask(page, copy[locale].ai.aiStartQuestion, locale);
            await close(page);
            console.log('Assistant keyboard and mobile layouts passed', locale);
        } finally {
            await context.close();
        }
    }
}

async function guest(page) {
    const { ai } = copy.en;
    await open(page);
    assert.equal(await ask(page, 'navigation'), null);
    await panel(page).locator('a[href="/register"]').waitFor();
    assert.equal(await panel(page).locator('a[href^="/settings"]').count(), 0);
    await control(page, 'copy').click();
    await panel(page).getByText(ai.aiCopied, { exact: true }).waitFor();
    assert.ok(
        await page.evaluate(
            async (value) => (await navigator.clipboard.readText()) === value,
            ai.aiSample,
        ),
    );
    await page.evaluate(() => navigator.clipboard.writeText(''));

    const followUp = 'Where can I find that?';
    await input(page).fill(followUp);
    await control(page, 'minimize').click();
    await panel(page).waitFor({ state: 'detached' });
    await open(page);
    await replies(page).first().waitFor();
    assert.ok((await input(page).inputValue()) === followUp);
    assert.ok(await ask(page, followUp));

    await control(page, 'new').click();
    await ask(page, 'How do I register?');
    await control(page, 'history').click();
    await control(page, 'thread').nth(1).waitFor();
    await control(page, 'thread')
        .filter({ hasText: /navigation/i })
        .click();
    await replies(page).nth(1).waitFor();
    await control(page, 'delete').click();
    await control(page, 'erase').click();
    await input(page).waitFor();
    await control(page, 'history').click();
    await control(page, 'thread').first().waitFor();
    assert.equal(await control(page, 'thread').count(), 1);
    await control(page, 'clear').click();
    await control(page, 'erase').click();
    await input(page).waitFor();

    await input(page).fill('simulate failure');
    await input(page).press('Enter');
    await control(page, 'retry').click();
    await replies(page).first().waitFor();
    await input(page).fill('slow reply');
    await input(page).press('Enter');
    await control(page, 'stop').click();
    await panel(page)
        .getByRole('status')
        .filter({ hasText: ai.aiStopped })
        .waitFor();
    await close(page);

    // A deliberately hostile display string must remain inert.
    await page.route(
        '**/assistant/messages',
        (route) =>
            route.fulfill({
                contentType: 'application/x-ndjson',
                body:
                    JSON.stringify({
                        type: 'done',
                        conversation: 'local',
                        message: {
                            role: 'assistant',
                            locale: 'en',
                            text: '<img src=x onerror=alert(1)>',
                            links: [
                                {
                                    url: 'https://example.invalid/',
                                    label: 'external',
                                },
                            ],
                            proposal: {
                                id: 'unauthorized',
                                appearance: 'dark',
                            },
                        },
                    }) + '\n',
            }),
        { times: 1 },
    );
    await open(page);
    await input(page).fill('Hello');
    await control(page, 'send').click();
    await replies(page)
        .getByText(/<img src=/)
        .waitFor();
    assert.equal(await replies(page).locator('a,img').count(), 0);
    assert.equal(await control(page, 'confirm').count(), 0);
    await close(page);
}

async function member(page, { number, freshPassword, deliverCode }) {
    const mobile = number('09');
    const password = freshPassword();
    const fill = (name, value) =>
        page.locator('input[name="' + name + '"]').fill(value);
    for (const [name, value] of Object.entries({
        name: 'Assistant Tester',
        mobile,
        password,
        password_confirmation: password,
    })) {
        await fill(name, value);
    }
    await page.locator('form:has(input[name=name]) [type=submit]').click();
    await page.waitForURL('/verify-mobile');
    await fill('code', await deliverCode(mobile, 'registration', 'en'));
    await page.locator('form:has(input[name=code]) [type=submit]').click();
    await page.waitForURL('/dashboard');

    await open(page);
    await control(page, 'history').click();
    await panel(page).getByText(copy.en.ai.aiEmpty, { exact: true }).waitFor();
    await control(page, 'new').click();
    await ask(page, 'navigation');
    await panel(page).locator('a[href="/settings/appearance"]').waitFor();
    await ask(page, 'dark mode');
    await control(page, 'cancel').click();
    await panel(page)
        .getByRole('status')
        .filter({ hasText: copy.en.ai.aiCancelled })
        .waitFor();
    await control(page, 'history').click();
    await control(page, 'thread')
        .filter({ hasText: /navigation/i })
        .click();
    await replies(page).nth(1).waitFor();
    assert.equal(await control(page, 'confirm').count(), 0);
    await ask(page, 'dark mode');
    await control(page, 'confirm').waitFor();
    await ask(page, 'yes');
    assert.equal(await page.locator('html.dark').count(), 0);
    await control(page, 'confirm').click();
    await panel(page)
        .getByRole('status')
        .filter({ hasText: copy.en.ai.aiApplied })
        .waitFor();
    await page.locator('html.dark').waitFor();
    assert.equal(await control(page, 'confirm').count(), 0);
    await close(page);
    await page.reload();
    await page.locator('html.dark').waitFor();
    const stale = await page.context().newPage();
    stale.setDefaultTimeout(10000);
    await stale.goto('/dashboard');
    await open(stale);
    await control(stale, 'history').click();
    await control(stale, 'thread').first().waitFor();
    await page
        .getByRole('button', { name: copy.en.common.menu, exact: true })
        .click();
    await page.locator('[data-test=logout-button]').click();
    await page.waitForURL('/');
    await panel(stale).waitFor({ state: 'detached' });
    await open(stale);
    await control(stale, 'history').click();
    await panel(stale)
        .getByRole('alert')
        .filter({ hasText: copy.en.common.expired })
        .waitFor();
    assert.equal(await control(stale, 'thread').count(), 0);
    await stale.close();
    await open(page);
    await control(page, 'history').click();
    await panel(page).getByText(copy.en.ai.aiEmpty, { exact: true }).waitFor();
    await close(page);
}

export async function checkAssistant(options) {
    const { browser, base, dir } = options;
    await assistantLanguages(browser, base, dir);
    const context = await browser.newContext({
        baseURL: base,
        permissions: ['clipboard-read', 'clipboard-write'],
    });
    const page = await context.newPage();
    await page.addInitScript(observeAssistantStreams);
    page.setDefaultTimeout(12000);
    const errors = [];
    const confirmations = [];
    const requests = [];
    page.on('pageerror', (error) => errors.push(error.name));
    page.on('request', (request) => {
        const path = new URL(request.url()).pathname;
        if (path.startsWith('/assistant')) requests.push(path);
        if (path.startsWith('/assistant/confirm/'))
            confirmations.push(request.method());
    });
    try {
        await page.goto('/register?source=fictional');
        await currentLanguage(page, 'en');
        assert.equal(requests.length, 0);
        await guest(page);
        assert.equal(confirmations.length, 0);
        await member(page, options);
        assert.deepEqual(confirmations, ['DELETE', 'POST']);
        assert.deepEqual(errors, []);
        assert.ok(
            await page.evaluate(
                () =>
                    !JSON.stringify([
                        localStorage,
                        sessionStorage,
                        history.state,
                    ]).includes('simulate failure'),
            ),
        );
        console.log(
            'Assistant guest and member history, streaming, retry, cancellation, confirmation and logout passed',
        );
    } finally {
        await context.close();
    }
}
