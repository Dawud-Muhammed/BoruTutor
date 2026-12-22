import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { requestHeaders } from '@/lib/http';
import type { LabelKey } from '@/types/workspace';

export type Fault = { error: LabelKey; fields?: Record<string, LabelKey> };
type Result<T> = { data: T; fault?: never } | { fault: Fault; data?: never };

export async function post<T>(
    url: string,
    scope: string,
    body: object,
    signal?: AbortSignal,
): Promise<Result<T>> {
    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: { ...requestHeaders(), 'X-Profile-Scope': scope },
            body: JSON.stringify(body),
            credentials: 'same-origin',
            redirect: 'error',
            cache: 'no-store',
            signal,
        });
        if (response.ok) return { data: await response.json() };
        switch (response.status) {
            case 401:
            case 419:
                return { fault: { error: 'expired' } };
            case 403:
            case 404:
                return { fault: { error: 'workUnavailable' } };
            case 409:
                return { fault: { error: 'agConflict' } };
            case 423:
                return { fault: { error: 'confirmHint' } };
            case 429:
                return { fault: { error: 'wait' } };
            case 422:
                return {
                    fault: {
                        error: 'prCheck',
                        fields: (await response.json()).errors,
                    },
                };
            default:
                return { fault: { error: 'failed' } };
        }
    } catch {
        return { fault: { error: 'offline' } };
    }
}

// Private terms are fetched after navigation and stay out of Inertia history.
export function useRead<T>(url: string, page?: number | object) {
    const scope = String(usePage().props.auth.user?.id);
    const [attempt, retry] = useState(0);
    const [last, set] = useState<{
        url: string;
        scope: string;
        page?: number | object;
        result: Result<T>;
    }>();
    const result =
        last?.scope === scope && last.url === url && last.page === page
            ? last.result
            : undefined;
    useEffect(() => {
        const abort = new AbortController();
        void post<T>(
            url,
            scope,
            typeof page === 'object' ? page : { page },
            abort.signal,
        ).then((value) => {
            if (!abort.signal.aborted) set({ url, scope, page, result: value });
        });
        return () => abort.abort();
    }, [scope, url, page, attempt]);
    const reload = useCallback(() => {
        set(undefined);
        retry((n) => n + 1);
    }, []);
    return { scope, result, reload };
}
