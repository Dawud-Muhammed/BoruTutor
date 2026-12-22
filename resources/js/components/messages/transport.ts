import { requestHeaders } from '@/lib/http';
import type { LabelKey } from '@/types/workspace';

type Result<T> = { data: T; error?: never } | { error: LabelKey; data?: never };
type Action = { url: string; method: string };

// Private reads stay outside Inertia's history snapshots. All endpoints require
// the account that opened this tab, including downloads and multipart uploads.
export async function request<T>(
    action: Action,
    scope: string,
    signal: AbortSignal,
    body?: object,
): Promise<Result<T>> {
    const headers = new Headers(requestHeaders());
    headers.set('X-Profile-Scope', scope);
    if (body instanceof FormData) headers.delete('Content-Type');
    try {
        const response = await fetch(action.url, {
            method: action.method.toUpperCase(),
            headers,
            body: body instanceof FormData ? body : JSON.stringify(body),
            signal: AbortSignal.any([signal, AbortSignal.timeout(30000)]),
            credentials: 'same-origin',
            cache: 'no-store',
            redirect: 'error',
        });
        if (response.ok) {
            if (action.method === 'get') {
                if (
                    response.headers.get('content-type')?.split(';')[0] !==
                    'image/jpeg'
                )
                    return { error: 'msgFile' };
                return { data: (await response.blob()) as T };
            }
            return { data: await response.json() };
        }
        switch (response.status) {
            case 401:
            case 403:
            case 404:
            case 419:
                return { error: 'msgExpired' };
            case 409:
                return { error: 'msgConflict' };
            case 413:
                return { error: 'msgFile' };
            case 422: {
                const { errors } = await response.json();
                const key = Object.values(errors ?? {})[0];
                return {
                    error:
                        key === 'msgFile' ||
                        key === 'msgExpired' ||
                        key === 'msgConflict'
                            ? key
                            : 'msgInvalid',
                };
            }
            case 429:
                return { error: 'wait' };
            default:
                return { error: 'failed' };
        }
    } catch {
        return { error: 'offline' };
    }
}
