import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';

// The public server has no preview flag, fixture URL, tutor records or sample identities.
// Intercept only this isolated tab's initial Inertia document.
export async function illustrate(page, long = false) {
    assert.equal(process.env.APP_URL, 'http://localhost:8014');
    const tutors = [
        {
            name: 'Dawit Alemu',
            subject: 'subjectMath',
            rating: 4.9,
            location: 'Bahir Dar',
            priceSantim: 45000,
        },
        {
            name: 'Sara Ahmed',
            subject: 'subjectEnglish',
            rating: 4.8,
            online: true,
            priceSantim: 35000,
        },
        {
            name: 'Samuel Bekele',
            subject: 'subjectPhysics',
            rating: 4.9,
            location: 'Addis Ababa',
            priceSantim: 50000,
        },
    ].map((entry, i) => ({
        ...entry,
        verified: true,
        unit: 'siteHour',
        portrait: '/fixture-' + i + '.webp',
        profileUrl: '/tutors/' + i,
        bookmark: { saved: false, url: '/tutors/' + i + '/bookmark' },
    }));
    for (const [i, tutor] of tutors.entries()) {
        await page.route('**' + tutor.portrait, (route) =>
            route.fulfill({
                path: fileURLToPath(
                    new URL(
                        './fixtures/portrait-' + i + '.webp',
                        import.meta.url,
                    ),
                ),
                contentType: 'image/webp',
            }),
        );
    }
    await page.route(process.env.APP_URL + '/', async (route) => {
        if (!route.request().isNavigationRequest()) return route.continue();
        const response = await route.fetch();
        const body = (await response.text()).replace(
            /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/,
            (match, start, json, end) => {
                const payload = JSON.parse(json);
                if (long) {
                    Object.assign(payload.props.site.fields, {
                        headline: 'Lesson'.repeat(8),
                        name: 'BoruTutor'.repeat(3),
                        courses: 'Learning materials for Ethiopia',
                    });
                    Object.assign(tutors[0], {
                        rating: null,
                        verified: false,
                        profileUrl: null,
                        bookmark: null,
                    });
                }
                payload.props.directory = { url: '/tutors', tutors };
                return (
                    start +
                    JSON.stringify(payload).replaceAll('<', '\\u003c') +
                    end
                );
            },
        );
        await route.fulfill({ response, body });
    });
    await page.goto('/');
    const cards = page.locator('[data-test=tutor-card]');
    await cards.last().waitFor();
    assert.equal(await cards.count(), 3);
    await page
        .locator('.student img,.tutor-card img')
        .evaluateAll((images) =>
            Promise.all(images.map((img) => img.decode())),
        );
    return cards;
}
