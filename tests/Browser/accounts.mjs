import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { randomBytes, randomInt } from 'node:crypto';

export function workspaceAccounts() {
    assert.equal(process.env.APP_URL, 'http://localhost:8014');
    assert.equal(process.env.DB_DATABASE, 'borututor_test');
    assert.equal(process.env.DB_USERNAME, 'borututor_test');
    assert.equal(process.env.AI_FAKE, 'true');
    assert.ok(!process.env.OPENAI_API_KEY);
    const start = randomInt(100000, 999999);
    const prefix = '+2519' + randomInt(1000000, 9999999);
    const names = {
        member: 'Demo Member',
        a: 'Staff A',
        b: 'Staff B',
        owner: 'Platform Owner',
    };
    const rows = Object.fromEntries(
        Object.entries(names).map(([key, name], i) => [
            key,
            {
                id: start + i,
                name,
                mobile: prefix + i,
                password: randomBytes(16).toString('hex') + '!aA1',
                secret: Array.from(
                    randomBytes(32),
                    (byte) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[byte % 32],
                ).join(''),
            },
        ]),
    );
    execFileSync(
        'php',
        ['artisan', 'test', 'tests/Browser/WorkspaceAccountsTest.php'],
        {
            env: {
                ...process.env,
                APP_ENV: 'testing',
                SMS_CATCHER_ENABLED: 'false',
                BROWSER_ACCOUNTS: JSON.stringify(rows),
            },
            stdio: 'pipe',
            timeout: 45000,
        },
    );
    return rows;
}

export function work() {
    execFileSync(
        'php',
        ['artisan', 'queue:work', 'database', '--stop-when-empty', '--sleep=1'],
        { stdio: 'pipe', timeout: 45000 },
    );
}
