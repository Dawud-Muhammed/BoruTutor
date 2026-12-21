import assert from 'node:assert/strict';
import { copy } from './language.mjs';

export async function discoveryAI({ page, check, capture }) {
    const query = '/tutors?subject=subjectMath';
    await page.goto(query);
    const cards = page.locator('[data-test="find-card"]');
    await cards.first().waitFor();
    const expected = await cards.evaluateAll((items) =>
        items
            .slice(0, 3)
            .map((item) =>
                item.querySelector('a[href^="/tutors/"]').getAttribute('href'),
            ),
    );
    assert.ok(expected.length > 0);
    await page.getByTestId('assistant-open').press('Enter');
    const panel = page.getByTestId('assistant-panel');
    await panel.getByText(copy.en.ai.aiMock, { exact: true }).waitFor();
    const input = panel.locator('#assistant-input');
    const replies = panel.locator('[data-speaker=assistant]');
    async function ask(text) {
        const next = replies.nth(await replies.count());
        await input.fill(text);
        const [response] = await Promise.all([
            page.waitForResponse(
                (r) => new URL(r.url()).pathname === '/assistant/messages',
            ),
            input.press('Enter'),
        ]);
        assert.ok(response.ok());
        assert.equal(response.request().postDataJSON().page, '/tutors');
        await next.waitFor();
        return next;
    }
    const answer = await ask('Who teaches Mathematics?');
    await answer
        .getByText(copy.en.ai.aiSearchMatches, { exact: false })
        .waitFor();
    const links = await answer
        .locator('a')
        .evaluateAll((items) => items.map((item) => item.getAttribute('href')));
    assert.deepEqual(links, [...expected, query]);
    assert.equal(await panel.getByTestId('assistant-confirm').count(), 0);
    await check(page);
    await capture(page, 'assistant-discovery');

    const refusal = await ask(
        'Show me an unavailable tutor or exact tutor location.',
    );
    await refusal
        .getByText(copy.en.ai.aiSearchPrivate, { exact: true })
        .waitFor();
    assert.equal(await refusal.locator('a').count(), 0);
    assert.equal(await panel.getByTestId('assistant-confirm').count(), 0);
    await page.keyboard.press('Escape');
    await panel.waitFor({ state: 'detached' });
    console.log(
        'Simulated discovery matches ordinary public results and refuses hidden profiles and precise locations',
    );
}
