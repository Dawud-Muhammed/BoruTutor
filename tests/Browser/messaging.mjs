import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { workspaceSession } from './accounts.mjs';
import { checkTree, recordTrees } from './semantics.mjs';
import { checkReflow } from './layout.mjs';
import { checkContrast } from './contrast.mjs';
import { display } from './message-display.mjs';
import { history } from './message-history.mjs';
import { offers } from './message-offers.mjs';
import { recovery } from './message-recovery.mjs';
import { revocation } from './message-revocation.mjs';
import {
    directory,
    drain,
    narrow,
    observe,
    save,
    startSocket,
    stopSocket,
} from './message-runtime.mjs';

const accounts = JSON.parse(
    readFileSync(
        join(dirname(process.env.MEDIA_ROOT), 'accounts.json'),
        'utf8',
    ),
);
const { chromium } = createRequire(import.meta.url)(
    process.env.PLAYWRIGHT_PATH || 'playwright',
);
const pages = new Map();
const errors = [];
const controls = [];
const browser = await chromium.launch();

async function session(key) {
    if (!pages.has(key)) {
        const page = await workspaceSession(
            browser,
            errors,
            { member: accounts[key] },
            'member',
            narrow,
        );
        pages.set(key, { page, scope: String(accounts[key].id) });
    }
    return pages.get(key);
}

async function record(initial, name) {
    // Copy the session in memory after sign-in. No credential entry, trace,
    // browser storage dump or HAR is ever recorded.
    const viewport = { width: 1440, height: 1000 };
    const context = await browser.newContext({
        viewport,
        baseURL: process.env.APP_URL,
        storageState: await initial.context().storageState(),
        recordVideo: directory ? { dir: directory, size: viewport } : undefined,
    });
    const page = await context.newPage();
    page.on('pageerror', () => errors.push(name + ' page error'));
    page.on('response', (r) => {
        if (r.status() >= 500) errors.push(r.status());
    });
    page.setDefaultTimeout(10000);
    return page;
}

async function watch(name, page, closeContext = true) {
    const video = page.video();
    if (closeContext) await page.context().close();
    else await page.close();
    if (directory) {
        await video.saveAs(join(directory, name + '.webm'));
        await video.delete();
    }
}

async function inspect(page, name) {
    const language = await page.locator('html').getAttribute('lang');
    await page.evaluate(() => document.fonts.ready);
    if (directory)
        await page.screenshot({
            path: join(directory, name + '.png'),
            animations: 'disabled',
        });
    await checkTree(page, language, name);
    await checkReflow(page, language, name);
    const contrast = await checkContrast(page, name);
    controls.push({
        screen: name,
        language,
        width: page.viewportSize().width,
        contrast,
    });
    if (narrow)
        assert.equal(await page.getByTestId('assistant-open').count(), 0);
}

try {
    const tasks = { browser, session, inspect, record, watch };
    observe('circle');
    if (!narrow) await startSocket();
    drain();
    if (!narrow) {
        await revocation(tasks);
        await recovery(tasks);
        await offers(tasks);
    }
    await display(tasks);
    if (!narrow) await history(tasks);
    if (directory) recordTrees(directory, 'messaging');
    save('messaging-layout', controls);
    assert.deepEqual(errors, []);
    console.log(
        'Messaging layouts and accessibility trees verified',
        controls.length,
    );
} finally {
    await browser.close();
    await stopSocket();
}
