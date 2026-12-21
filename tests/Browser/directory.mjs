import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';

export function publishTutors() {
    assert.equal(process.env.APP_URL, 'http://localhost:8014');
    assert.equal(process.env.DB_DATABASE, 'borututor_test');
    assert.equal(process.env.DB_USERNAME, 'borututor_test');
    execFileSync(
        'php',
        ['artisan', 'test', 'tests/Browser/FeaturedTutorsTest.php'],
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
}

export async function featuredCards(page) {
    await page.goto('/');
    const cards = page.locator('.featured [data-test=find-card]');
    await cards.last().waitFor();
    assert.equal(await cards.count(), 3);
    assert.deepEqual(await cards.locator('h3 bdi').allTextContents(), [
        'Hewan Tadesse',
        'Mahlet Abebe',
        'Yonas Bekele',
    ]);
    assert.equal(await cards.locator('[data-test=save-login]').count(), 3);
    assert.equal(await cards.locator('[data-test=find-profile]').count(), 3);
    await cards.last().scrollIntoViewIfNeeded();
    await cards.locator('img').nth(2).waitFor();
    await page
        .locator('.student img,.featured img')
        .evaluateAll((images) =>
            Promise.all(images.map((img) => img.decode())),
        );
    return cards;
}
