import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { requestHeaders } from '@/lib/http';
import { read, preview, store } from '@/routes/offers';
import type { Desk, Filters, Fault } from './types';

export function useDesk(publicId: string, initialTutor?: string) {
    const scope = String(usePage().props.auth.user?.id ?? 'guest');
    const [filters, setFilters] = useState<Filters>(() =>
        initialTutor ? { tutor: initialTutor } : {},
    );
    const [desk, setDesk] = useState<Desk>();
    const [busy, loading] = useState(true);
    const [fault, fail] = useState<Fault>();
    const [saved, announce] = useState(false);
    const [readRequest, request] = useState<{
        filters: Filters;
        outcome?: 'saved' | 'conflict';
    }>({ filters });
    const [generation, bump] = useState(0);
    const writing = useRef(false);
    const notice = useRef<HTMLParagraphElement>(null);
    const endpoint = read.url(publicId);
    useEffect(() => {
        const controller = new AbortController();
        post(endpoint, scope, readRequest.filters, controller.signal)
            .then(async (response) => {
                if (controller.signal.aborted) return;
                if (!response.ok) {
                    const error = await failure(response);
                    if (controller.signal.aborted) return;
                    setDesk(undefined);
                    fail(error);
                    return;
                }
                const snapshot: Desk = await response.json();
                if (controller.signal.aborted) return;
                setDesk(snapshot);
                setFilters(readRequest.filters);
                if (readRequest.outcome) {
                    bump((n) => n + 1);
                    if (readRequest.outcome === 'saved') announce(true);
                    else fail({ error: 'ofConflict' });
                }
            })
            .catch(() => {
                if (!controller.signal.aborted) fail({ error: 'offline' });
            })
            .finally(() => {
                if (!controller.signal.aborted) loading(false);
            });
        return () => controller.abort();
    }, [endpoint, scope, readRequest]);
    useEffect(() => {
        if (fault || saved) notice.current?.focus();
    }, [fault, saved]);
    function clear() {
        fail(undefined);
        announce(false);
    }
    function refresh(next: Filters) {
        if (busy) return;
        clear();
        loading(true);
        request({ filters: next });
    }
    async function submit(body: Record<string, unknown>, review = false) {
        if (!desk || busy || writing.current) return;
        clear();
        writing.current = true;
        let reload = false;
        loading(true);
        try {
            const url = review ? preview.url(publicId) : store.url(publicId);
            const response = await post(url, scope, {
                revision: desk.request.revision,
                ...body,
            });
            if (!response.ok) {
                const problem = await failure(response);
                fail(problem);
                if (problem.error === 'ofConflict') {
                    reload = true;
                    setDesk(undefined);
                    request({ filters: {}, outcome: 'conflict' });
                }
                if (problem.error === 'expired') setDesk(undefined);
                return;
            }
            if (review) {
                const { total }: { total: number } = await response.json();
                return { total };
            }
            reload = true;
            setDesk(undefined);
            request({ filters: {}, outcome: 'saved' });
            return { total: 0 };
        } catch {
            fail({ error: 'offline' });
        } finally {
            writing.current = false;
            if (!reload) loading(false);
        }
    }
    return {
        desk,
        filters,
        busy,
        saved,
        fault,
        notice,
        generation,
        refresh,
        submit,
        clear,
    };
}
export type DeskActions = ReturnType<typeof useDesk>;
export type Controls = DeskActions & { desk: Desk };

function post(url: string, scope: string, body: object, signal?: AbortSignal) {
    return fetch(url, {
        method: 'POST',
        headers: { ...requestHeaders(), 'X-Profile-Scope': scope },
        body: JSON.stringify(body),
        credentials: 'same-origin',
        redirect: 'error',
        cache: 'no-store',
        signal,
    });
}

async function failure(response: Response): Promise<Fault> {
    switch (response.status) {
        case 409:
            return { error: 'ofConflict' };
        case 403:
        case 419:
        case 401:
            return { error: 'expired' };
        case 404:
            return { error: 'workUnavailable' };
        case 429:
            return { error: 'wait' };
        case 422: {
            const { errors } = await response.json().catch(() => ({}));
            return { error: 'prCheck', fields: errors };
        }
        default:
            return { error: 'failed' };
    }
}
