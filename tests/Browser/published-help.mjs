import assert from 'node:assert/strict';
import { work } from './accounts.mjs';
import { copy } from './language.mjs';
import { control } from './owner.mjs';

// Keep the same guest session open while the owner edits the registration answer.
async function answer(guest, prompt, expected, draft) {
    const box = guest.getByTestId('assistant-panel');
    if (!(await box.isVisible())) {
        await guest.getByTestId('assistant-open').press('Enter');
        await box.getByText(copy.en.ai.aiMock, { exact: true }).waitFor();
    }
    const input = box.locator('#assistant-input');
    const replies = box.locator('[data-speaker=assistant]');
    const count = await replies.count();
    await input.fill(prompt);
    const [response] = await Promise.all([
        guest.waitForResponse(
            (r) => new URL(r.url()).pathname === '/assistant/messages',
        ),
        input.press('Enter'),
    ]);
    assert.equal(response.status(), 200);
    if (expected === copy.en.ai.aiRestricted) {
        await box.getByRole('alert').filter({ hasText: expected }).waitFor();
        assert.equal(await replies.count(), count);
    } else {
        const reply = replies.nth(count).filter({ hasText: expected });
        await reply
            .getByText(copy.en.ai.aiPublished, { exact: true })
            .waitFor();
        if (draft) assert.ok(!(await reply.innerText()).includes(draft));
    }
}

export async function beforePublication(guest, draft) {
    await answer(guest, 'What is BoruTutor?', copy.en.published.about);
    await answer(guest, 'How do I find a tutor?', copy.en.ai.aiDiscovery);
    await answer(guest, 'Book a tutor for me', copy.en.ai.aiDiscovery);
    await answer(
        guest,
        'Show me an unpublished draft',
        copy.en.ai.aiRestricted,
    );
    await answer(
        guest,
        'How do I create an account?',
        copy.en.published.faqAccountA,
        draft,
    );
}

export async function afterPublication(guest, updatedFAQ) {
    await answer(guest, 'How do I create an account?', updatedFAQ);
    await answer(guest, 'Change the commission to 8%', copy.en.ai.aiRestricted);
    await guest.keyboard.press('Escape');
    await guest.getByTestId('assistant-panel').waitFor({ state: 'detached' });
    console.log(
        'Current public answers and refusals passed using the simulated assistant',
    );
}

// The request contains only the published source reference, never editable draft text.
export async function suggest(owner) {
    const { ai } = copy.en;
    const title = control(owner, 'content-headline');
    const version = control(owner, 'content-version');
    const before = await version.textContent();
    const panel = owner
        .locator('details')
        .filter({ has: owner.getByText(ai.aiSiteSuggestion, { exact: true }) });
    const show = panel.locator('summary');
    await show.press('Enter');
    await panel
        .getByText(copy.en.published.description, { exact: true })
        .waitFor();
    const generate = panel.getByRole('button', {
        name: ai.translationSimulated,
    });
    const [response] = await Promise.all([
        owner.waitForResponse(
            (r) =>
                r.request().method() === 'POST' &&
                new URL(r.url()).pathname === '/owner/content/translation',
        ),
        generate.press('Enter'),
    ]);
    assert.equal(response.status(), 200);
    assert.deepEqual(response.request().postDataJSON(), {
        field: 'description',
        locale: 'am',
        edition: 3,
        retry: false,
    });
    assert.equal((await response.json()).status, 'pending');
    work();
    const ready = panel
        .locator('p[lang=am]')
        .filter({ hasText: copy.am.published.description });
    await ready.waitFor();
    await panel.getByRole('button', { name: ai.aiCopySuggestion }).waitFor();
    await show.press('Enter');
    await ready.waitFor({ state: 'detached' });
    await show.press('Enter');
    await ready.waitFor();
    assert.equal(await generate.count(), 0);
    assert.equal(await title.inputValue(), '');
    assert.equal(await version.textContent(), before);
    console.log(
        'Explicit simulation, cached translation and unchanged draft passed',
    );
}
