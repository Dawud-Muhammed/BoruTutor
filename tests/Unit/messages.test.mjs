import assert from 'node:assert/strict';
import { test } from 'node:test';
import { calendarInZone } from '../../resources/js/lib/calendar.ts';
import {
    merge,
    seenByMe,
} from '../../resources/js/components/messages/timeline.ts';

const addis = calendarInZone('Africa/Addis_Ababa');
function page(ids, changes = {}) {
    return {
        thread: { publicId: 'a' },
        items: ids.map((id) => ({ id: String(id) })),
        older: false,
        newer: false,
        readThrough: null,
        ...changes,
    };
}
const ids = (rows) => rows.items.map((row) => row.id);

await test('Earlier history and repeated recovery pages retain one chronological slice', () => {
    const first = merge(undefined, page([8, 9, 10], { older: true }), false);
    const next = page([10, 11, 15], { older: true, newer: true });
    const received = merge(merge(first, next, false), next, false);
    const older = merge(received, page([1, 6, 8], { newer: true }), true);
    assert.deepEqual(ids(older), ['1', '6', '8', '9', '10', '11', '15']);
    assert.equal(older.older, false);
    assert.equal(older.newer, true);
    const complete = merge(older, page([16], { older: true }), false);
    assert.equal(complete.older, false);
    assert.equal(complete.newer, false);
    assert.deepEqual(ids(first), ['8', '9', '10']);
});

await test('A new message after the displayed read position stays unread across Addis midnight', () => {
    const a = '9007199254740992',
        b = '9007199254740993';
    const first = page([a], { readThrough: a });
    first.items[0].time = '2023-09-11T20:59:59Z';
    const next = page([a, b], { readThrough: a });
    next.items[1].time = '2023-09-11T21:00:00Z';
    const recovered = merge(first, next, false);
    assert.deepEqual(ids(recovered), [a, b]);
    for (const calendar of ['ethiopian', 'gregorian']) {
        const dates = recovered.items.map((item) => addis(item.time)[calendar]);
        assert.deepEqual(
            dates.map((d) => [d.year, d.month, d.day]),
            calendar === 'ethiopian'
                ? [
                      [2015, 13, 6],
                      [2016, 1, 1],
                  ]
                : [
                      [2023, 9, 11],
                      [2023, 9, 12],
                  ],
        );
        assert.deepEqual(
            ids(recovered).map((id) => seenByMe(id, recovered.readThrough)),
            [true, false],
        );
    }
    const marked = merge(recovered, page([], { readThrough: b }), false);
    assert.equal(seenByMe(b, marked.readThrough), true);
    assert.equal(seenByMe(a, null), false);
});

await test('No rows or read markers cross conversations', () => {
    const prior = page([10, 11], { readThrough: '10' });
    const next = page([], { thread: { publicId: 'b' } });
    assert.deepEqual(merge(prior, next, false), next);
});

await test('A delayed older page cannot restore write access or rewind the read position', () => {
    const fresh = page([4, 5], {
        thread: { publicId: 'a', canSend: false, unread: 0 },
        readThrough: '5',
    });
    const earlier = page([1, 2, 3], {
        thread: { publicId: 'a', canSend: true, unread: 3 },
        readThrough: '1',
    });
    const merged = merge(fresh, earlier, true);
    assert.equal(merged.thread.canSend, false);
    assert.equal(merged.thread.unread, 0);
    assert.equal(merged.readThrough, '5');
    assert.deepEqual(ids(merged), ['1', '2', '3', '4', '5']);
});
