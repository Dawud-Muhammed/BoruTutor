import type { History } from './types';

// IDs are PostgreSQL bigint strings. Ignore overlapping slices, keep the
// server order and only replace the boundary that the request asked for.
export function merge(
    current: History | undefined,
    page: History,
    earlier: boolean,
): History {
    if (!current || current.thread.publicId !== page.thread.publicId)
        return page;
    const edge = earlier ? current.items.at(0) : current.items.at(-1);
    const fresh = edge
        ? page.items.filter((item) =>
              earlier
                  ? BigInt(item.id) < BigInt(edge.id)
                  : BigInt(item.id) > BigInt(edge.id),
          )
        : page.items;
    return {
        // An older page can arrive after a permissions or unread update.
        // Only the latest page may replace live thread metadata.
        ...(earlier ? current : page),
        items: earlier
            ? [...fresh, ...current.items]
            : [...current.items, ...fresh],
        older: earlier ? page.older : current.older,
        newer: earlier ? current.newer : page.newer,
    };
}

export function seenByMe(id: string, readThrough: string | null) {
    return readThrough !== null && BigInt(id) <= BigInt(readThrough);
}
