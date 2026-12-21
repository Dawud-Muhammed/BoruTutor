import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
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
export function useRead<T>(url: string, page?: number) {
    const scope = String(usePage().props.auth.user?.id);
    const [attempt, retry] = useState(0);
    const [result, set] = useState<Result<T>>();
    useEffect(() => {
        const abort = new AbortController();
        void post<T>(url, scope, { page }, abort.signal).then((value) => {
            if (!abort.signal.aborted) set(value);
        });
        return () => abort.abort();
    }, [scope, url, page, attempt]);
    function reload() {
        set(undefined);
        retry((n) => n + 1);
    }
    return { scope, result, reload };
}
