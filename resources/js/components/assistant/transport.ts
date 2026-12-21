import { defaults, validPreferences } from '@/hooks/use-appearance';
import type { Preferences } from '@/hooks/use-appearance';
import { requestHeaders } from '@/lib/http';
import { isLocale } from '@/lib/translations';
import type { Locale } from '@/lib/translations';

export type Thread = { id: string; title: string };
const presets = {
    light: { appearance: 'light' },
    dark: { appearance: 'dark' },
    system: { appearance: 'system' },
    text125: { textSize: 125 },
    text150: { textSize: 150 },
    text175: { textSize: 175 },
    text200: { textSize: 200 },
    contrast: { contrast: true },
    reducedMotion: { reducedMotion: true },
    resetPreferences: defaults,
} satisfies Record<string, Partial<Preferences>>;
export type Proposal = { id: string; appearance: keyof typeof presets };
export type Message = {
    role: 'user' | 'assistant';
    text: string;
    locale: Locale;
    provider?: 'live' | 'simulated' | 'site' | 'unknown';
    links?: { url: string; label: string; locale?: Locale }[];
    proposal?: Proposal | null;
};
export type Resume = { conversation: string | null; draft: string };

const reasons = {
    limit: 'aiLimit',
    unsafe: 'aiUnsafe',
    private: 'aiPrivate',
    profile: 'aiProfileRefusal',
    restricted: 'aiRestricted',
    busy: 'aiBusy',
    duplicate: 'aiInterrupted',
    expired: 'expired',
    credentials: 'aiProviderSetup',
    permission: 'aiProviderSetup',
    model: 'aiProviderSetup',
    parameters: 'aiProviderSetup',
    credits: 'aiProviderSetup',
    rate: 'aiLimit',
    timeout: 'aiInterrupted',
    interrupted: 'aiInterrupted',
    network: 'aiInterrupted',
    unavailable: 'aiUnavailable',
    stopped: 'aiStopped',
    invalid: 'aiProblem',
} as const;

export function problem(error: unknown, sending: boolean) {
    if (error instanceof Error && Object.hasOwn(reasons, error.message)) {
        return reasons[error.message as keyof typeof reasons];
    }
    // A disconnected stream can follow a successful database write.
    if (sending) return 'aiInterrupted';
    return navigator.onLine ? 'aiProblem' : 'offline';
}

// An empty or dot segment must never turn a single deletion into "clear all".
function recordId(value: string) {
    if (!/^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i.test(value))
        throw new Error();
    return value;
}

async function request(
    scope: string,
    signal: AbortSignal,
    path: string,
    method = 'GET',
    data?: object,
) {
    const response = await fetch('/assistant' + path, {
        signal,
        method,
        headers: { ...requestHeaders(), 'X-AI-Scope': scope },
        credentials: 'same-origin',
        redirect: 'error',
        cache: 'no-store',
        body: data ? JSON.stringify(data) : undefined,
    });
    if ([401, 403, 409, 419].includes(response.status)) {
        const failure = await response.json().catch(() => null);
        throw new Error(failure?.reason ?? 'expired');
    }
    if (response.status === 429) throw new Error('limit');
    if (!response.ok) {
        const failure = await response.json().catch(() => null);
        throw new Error(failure?.reason ?? 'unavailable');
    }
    return response;
}

export async function history(scope: string, signal: AbortSignal) {
    const result: { conversations: Thread[] } = await (
        await request(scope, signal, '')
    ).json();
    if (
        !Array.isArray(result.conversations) ||
        !result.conversations.every(
            (row) =>
                typeof row.id === 'string' && typeof row.title === 'string',
        )
    )
        throw new Error();
    return result.conversations;
}

function message(row: Message) {
    if (
        !row ||
        !isLocale(row.locale) ||
        !['user', 'assistant'].includes(row.role) ||
        typeof row.text !== 'string'
    )
        throw new Error();
    if (
        row.links &&
        (!Array.isArray(row.links) ||
            !row.links.every(
                (link) =>
                    typeof link.url === 'string' &&
                    typeof link.label === 'string' &&
                    (link.locale === undefined || isLocale(link.locale)),
            ))
    )
        throw new Error();
    if (
        row.proposal &&
        (typeof row.proposal.id !== 'string' ||
            typeof row.proposal.appearance !== 'string' ||
            !Object.hasOwn(presets, row.proposal.appearance))
    )
        throw new Error();
    return row;
}

export async function loadMessages(
    scope: string,
    signal: AbortSignal,
    id: string,
) {
    const result: { messages: Message[] } = await (
        await request(scope, signal, '/' + recordId(id))
    ).json();
    return result.messages.map(message);
}

export async function remove(
    scope: string,
    signal: AbortSignal,
    id: string | null,
) {
    await request(
        scope,
        signal,
        id === null ? '' : '/' + recordId(id),
        'DELETE',
    );
}

export async function cancelPreference(
    scope: string,
    signal: AbortSignal,
    proposal: Proposal,
) {
    await request(scope, signal, '/confirm/' + recordId(proposal.id), 'DELETE');
}

export async function confirmPreference(
    scope: string,
    signal: AbortSignal,
    proposal: Proposal,
) {
    const result: { preferences: Preferences } = await (
        await request(
            scope,
            signal,
            '/confirm/' + recordId(proposal.id),
            'POST',
            {},
        )
    ).json();
    const changes = presets[proposal.appearance];
    if (!validPreferences(result.preferences)) throw new Error();
    for (const [name, expected] of Object.entries(changes)) {
        if (result.preferences[name as keyof Preferences] !== expected)
            throw new Error();
    }
    return result.preferences;
}

type Update =
    | { type: 'delta'; text: string }
    | { type: 'done'; conversation: string; message: Message }
    | { type: 'error'; reason: string };

export async function sendMessage(
    scope: string,
    signal: AbortSignal,
    { conversation, draft }: Resume,
    locale: Locale,
    onDelta: (delta: string) => void,
) {
    const response = await request(scope, signal, '/messages', 'POST', {
        message: draft,
        conversation,
        locale,
        page: window.location.pathname,
        requestId: crypto.randomUUID(),
    });
    if (!response.body) throw new Error('interrupted');
    const reader = response.body
        .pipeThrough(new TextDecoderStream())
        .getReader();
    let pending = '';
    let result: Extract<Update, { type: 'done' }> | undefined;
    try {
        while (true) {
            const { done, value } = await reader.read();
            signal.throwIfAborted();
            const lines = (pending + (value ?? '')).split('\n');
            pending = done ? '' : (lines.pop() ?? '');
            for (const line of lines) {
                if (!line.trim()) continue;
                if (result) throw new Error('interrupted');
                const update: Update = JSON.parse(line);
                if (update.type === 'error') throw new Error(update.reason);
                if (update.type === 'done') {
                    if (
                        !update.conversation ||
                        typeof update.conversation !== 'string' ||
                        (conversation &&
                            conversation !== update.conversation) ||
                        message(update.message).role !== 'assistant'
                    )
                        throw new Error('interrupted');
                    result = update;
                    continue;
                }
                if (update.type !== 'delta' || typeof update.text !== 'string')
                    throw new Error('interrupted');
                onDelta(update.text);
            }
            if (done) {
                if (!result) throw new Error('interrupted');
                return result;
            }
        }
    } finally {
        await reader.cancel().catch(() => undefined);
        reader.releaseLock();
    }
}
