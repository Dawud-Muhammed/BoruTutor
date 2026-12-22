import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { requestHeaders } from '@/lib/http';
import { index, search } from '@/routes/discovery';
import type {
    DiscoveryProps,
    SearchFilters,
    SearchResults,
} from '@/types/discovery';
import type { LabelKey } from '@/types/workspace';

const publicKeys = [
    'q',
    'subject',
    'grade',
    'language',
    'method',
    'format',
    'unit',
    'min',
    'max',
    'day',
    'date',
    'start',
    'end',
    'volunteer',
    'area',
    'radius',
    'sort',
    'page',
] as const;

// The support checklist and location stay in this tab's component state.
// A history restore always starts from the public criteria.
function safeFilters(criteria: SearchFilters) {
    return Object.fromEntries(
        publicKeys.flatMap((key) => {
            const value = criteria[key];
            if (!value || (key === 'page' && value === 1)) return [];
            if (
                criteria.lat != null &&
                ['radius', 'page', 'sort'].includes(key)
            )
                return [];
            if (criteria.support?.length && key === 'page') return [];
            return [[key, value]];
        }),
    );
}

export function unsafeKeyword(term: string): boolean {
    return /[<>\p{Cc}\p{Cf}]|\p{Nd}{1,3}\.\p{Nd}+\s*[,; ]\s*[+-]?\p{Nd}{1,3}\.\p{Nd}+/u.test(
        term.normalize('NFKC'),
    );
}

export function hasOrigin(filters: SearchFilters) {
    return Boolean(filters.area) || filters.lat != null;
}

export type Edit = (patch: SearchFilters) => void;

export function updateFilters(filters: SearchFilters, patch: SearchFilters) {
    const next = { ...filters, ...patch, page: 1 };
    if ('format' in patch && next.format !== 'formatInPerson') {
        delete next.area;
        delete next.lat;
        delete next.lng;
    }
    if ('area' in patch && next.area) {
        delete next.lat;
        delete next.lng;
        next.format = 'formatInPerson';
    }
    if (!hasOrigin(next)) {
        delete next.radius;
        if (next.sort === 'nearest') delete next.sort;
    } else next.radius ??= 5;
    if (
        'unit' in patch &&
        !next.unit &&
        ['high', 'low'].includes(next.sort ?? '')
    )
        delete next.sort;
    return next;
}

type Fault = { key: LabelKey; field?: string };

export function useSearch(initial: DiscoveryProps) {
    const scope = String(usePage().props.auth.user?.id ?? 'guest');
    const [draft, setDraft] = useState<SearchFilters>({ ...initial.filters });
    const [applied, setApplied] = useState<SearchFilters>({
        ...initial.filters,
    });
    const [results, setResults] = useState(initial.results);
    const [busy, setBusy] = useState(false);
    const [fault, report] = useState<Fault | null>(
        initial.error ? { key: initial.error, field: 'q' } : null,
    );
    const active = useRef<{
        controller: AbortController;
        background: boolean;
    } | null>(null);
    useEffect(() => () => active.current?.controller.abort(), []);
    function cancel() {
        active.current?.controller.abort();
        active.current = null;
        setBusy(false);
        report(null);
    }
    function edit(patch: SearchFilters) {
        if (!active.current?.background) cancel();
        const next = updateFilters(draft, patch);
        setDraft(next);
        // Expiry or discard must never submit other edits still in progress.
        // Refresh only the last applied filters and leave keyboard focus alone.
        if (applied.lat != null && next.lat == null)
            void run(updateFilters(applied, patch), true);
    }
    async function run(
        next: SearchFilters = { ...draft, page: 1 },
        background = false,
    ) {
        cancel();
        if (!background) setDraft(next);
        if (applied.lat != null && next.lat == null) {
            // A failed or interrupted replacement must not leave stale local
            // cards, counts or pagination under a new, wider search.
            setApplied(
                updateFilters(applied, { lat: undefined, lng: undefined }),
            );
            setResults({ tutors: [], total: 0, page: 1, last: 1 });
        }
        if (next.q && unsafeKeyword(next.q)) {
            report({ key: 'dsKeyword', field: 'q' });
            return;
        }
        const controller = new AbortController();
        active.current = { controller, background };
        const criteria = Object.fromEntries(
            Object.entries(next).filter(
                ([, v]) => v !== '' && v != null && v !== false,
            ),
        );
        setBusy(true);
        const timer = window.setTimeout(
            () => controller.abort('timeout'),
            20000,
        );
        try {
            const response = await fetch(search.url(), {
                method: search().method,
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                headers: { ...requestHeaders(), 'X-Profile-Scope': scope },
                signal: controller.signal,
                body: JSON.stringify(criteria),
            });
            if (response.status === 422) {
                const data: {
                    errors?: Record<string, string[]>;
                    error?: LabelKey;
                } = await response.json();
                if (controller.signal.aborted) return;
                report({
                    key: data.error ?? 'dsInvalid',
                    field:
                        Object.keys(data.errors ?? {})[0]?.split('.')[0] ?? 'q',
                });
                return;
            }
            if (controller.signal.aborted) return;
            if (!response.ok) {
                report({
                    key:
                        response.status === 419
                            ? 'expired'
                            : response.status === 429
                              ? 'wait'
                              : 'failed',
                });
                return;
            }
            const page: SearchResults = await response.json();
            if (controller.signal.aborted) return;
            const current: SearchFilters = { ...criteria, page: page.page };
            setApplied(current);
            setResults(page);
            const filters = safeFilters(current);
            router.replace({
                url: index.url({ query: filters }),
                preserveState: true,
                preserveScroll: true,
                props: (previous) => ({ ...previous, filters, error: null }),
            });
            if (background) return;
            requestAnimationFrame(() => {
                if (controller.signal.aborted) return;
                const heading = document.getElementById('find-results');
                heading?.focus({ preventScroll: true });
                if (
                    heading &&
                    (heading.getBoundingClientRect().top < 0 ||
                        heading.getBoundingClientRect().bottom >
                            window.innerHeight)
                )
                    heading.scrollIntoView({ block: 'start' });
            });
        } catch {
            if (
                !controller.signal.aborted ||
                controller.signal.reason === 'timeout'
            )
                report({ key: 'offline' });
        } finally {
            window.clearTimeout(timer);
            if (active.current?.controller === controller) {
                active.current.background = false;
                setBusy(false);
            }
        }
    }
    useEffect(() => {
        if (fault) document.getElementById('find-error')?.focus();
    }, [fault]);
    return { draft, edit, applied, results, run, busy, cancel, fault };
}
