import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { once } from 'node:events';
import { mkdirSync, realpathSync, statSync, writeFileSync } from 'node:fs';
import { connect } from 'node:net';
import { join, resolve } from 'node:path';
import { setTimeout as pause } from 'node:timers/promises';

const env = process.env;
assert.equal(env.APP_URL, 'http://localhost:8014');
assert.equal(env.APP_ENV, 'testing');
assert.equal(env.DB_DATABASE, 'borututor_test');
assert.equal(env.DB_USERNAME, 'borututor_test');
assert.equal(env.DB_QUEUE, 'demo');
assert.equal(env.AI_FAKE, 'true');
assert.ok(!env.OPENAI_API_KEY);

export const narrow = env.AI_ASSISTANT_ENABLED === 'false';
export const directory = env.EVIDENCE_DIR;
if (directory) {
    mkdirSync(directory, { recursive: true, mode: 0o700 });
    assert.equal(statSync(directory).mode & 0o777, 0o700);
    assert.equal(realpathSync(directory), resolve(directory));
    assert.ok(!realpathSync(directory).startsWith(process.cwd() + '/'));
}

export function save(name, values) {
    if (directory)
        writeFileSync(
            join(directory, name + '.json'),
            JSON.stringify(values, null, 2),
            { mode: 0o600 },
        );
}

export function observe(key, action = 'inspect') {
    return JSON.parse(
        execFileSync(
            'php',
            ['tests/Browser/message-observer.php', key, action],
            {
                encoding: 'utf8',
                stdio: ['ignore', 'pipe', 'pipe'],
            },
        ),
    );
}

// No long-running worker can race the tests. Each barrier releases the same
// encrypted jobs a normal worker would see after commit.
export function drain() {
    execFileSync(
        'php',
        [
            'artisan',
            'queue:work',
            'database',
            '--queue=demo',
            '--stop-when-empty',
            '--sleep=0',
            '--tries=1',
            '--quiet',
        ],
        { stdio: 'ignore' },
    );
    const state = observe('circle');
    assert.equal(state.failed, 0, 'No failed queue deliveries');
    assert.equal(state.queued, 0, 'Demo queue drained');
}

let reverb;

function listening() {
    return new Promise((resolve) => {
        const client = connect(8087, '127.0.0.1');
        client.once('error', () => resolve(false));
        client.once('connect', () => {
            client.destroy();
            resolve(true);
        });
    });
}

export async function startSocket() {
    assert.equal(env.BROADCAST_CONNECTION, 'reverb');
    assert.equal(env.REVERB_SERVER_HOST, '127.0.0.1');
    assert.equal(env.REVERB_PORT, '8087');
    assert.ok(!reverb && !(await listening()));
    reverb = spawn(
        'php',
        [
            'artisan',
            'reverb:start',
            '--host=127.0.0.1',
            '--port=8087',
            '--quiet',
        ],
        { stdio: 'ignore' },
    );
    for (let i = 0; i < 100; i++) {
        assert.equal(reverb.exitCode, null, 'Reverb exited during startup');
        if (await listening()) return;
        await pause(50);
    }
    assert.fail('Loopback Reverb did not start');
}

export async function stopSocket() {
    if (!reverb) return;
    if (reverb.exitCode === null && !reverb.signalCode) {
        const exit = once(reverb, 'exit');
        reverb.kill('SIGTERM');
        const timer = setTimeout(() => reverb.kill('SIGKILL'), 5000);
        await exit;
        clearTimeout(timer);
    }
    reverb = undefined;
    assert.ok(!(await listening()), 'Reverb listener stopped');
}

export const item = (scope, name) =>
    scope.locator('[data-test="' + name + '"]');
export const enter = (scope, name) => item(scope, name).press('Enter');
export const row = (page, text) =>
    item(page, 'thread-row').filter({ hasText: text });
export const active = (page, id) =>
    page.locator('[data-test=thread-active][data-id="' + id + '"]');
export const connection = (page, state) =>
    page.locator('[data-test=thread-connection][data-state="' + state + '"]');

export async function send(page, text) {
    await item(page, 'thread-body').fill(text);
    await enter(page, 'thread-send');
    await row(page, text).waitFor();
    assert.equal(await row(page, text).count(), 1);
}

// Issue negative requests with this very tab's CSRF protection and account
// scope, even after the application removes the corresponding controls.
export async function request(page, path, scope, data) {
    const cookie = (await page.context().cookies()).find(
        (c) => c.name === 'XSRF-TOKEN',
    );
    return page.request.fetch(path, {
        method: data ? 'POST' : 'GET',
        maxRedirects: 0,
        headers: {
            Accept: 'application/json',
            Origin: env.APP_URL,
            'X-XSRF-TOKEN': decodeURIComponent(cookie?.value ?? ''),
            'X-Profile-Scope': scope,
            'X-Inbox-Scope': scope,
        },
        data,
    });
}
