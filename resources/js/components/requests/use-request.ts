import { router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { useLanguage } from '@/hooks/use-language';
import { requestHeaders } from '@/lib/http';
import { index, show, store, transition, update } from '@/routes/requests';
import type { LabelKey } from '@/types/workspace';
import { labels, states } from './terms';
import type { Issues, Saved, Terms } from './terms';

type ResponseData = Saved & { manage: boolean };
type Intent = 'draft' | 'open' | 'closed' | 'withdrawn';
type Attempt = {
    input: string;
    key: string;
    base: Saved | null;
    saved?: ResponseData;
};

function failure(code: number): LabelKey {
    if (code === 419 || code === 401) return 'expired';
    if (code === 429) return 'wait';
    if ([403, 404, 409].includes(code)) return 'rqRosterChanged';
    return code === 422 ? 'rqInvalid' : 'offline';
}
class Invalid extends Error {
    constructor(public issues: Issues) {
        super();
    }
}

export function useRequest(
    record: Saved | null,
    report: (issues: Issues) => void,
) {
    const { auth } = usePage().props;
    const { t } = useLanguage();
    const [busy, setBusy] = useState(false);
    const [locked, setLocked] = useState(!!record);
    const running = useRef(false);
    const previous = useRef<Attempt | null>(null);
    async function send(
        route: { url: string; method: string },
        payload: object,
    ): Promise<ResponseData> {
        const response = await fetch(route.url, {
            method: route.method.toUpperCase(),
            credentials: 'same-origin',
            redirect: 'error',
            headers: {
                ...requestHeaders(),
                'X-Profile-Scope': String(auth.user?.id),
            },
            body: JSON.stringify(payload),
        });
        if (response.ok) return response.json();
        const issues: Issues = {};
        if (response.status === 422) {
            const { errors } = await response.json().catch(() => ({}));
            for (const [field, messages] of Object.entries(errors ?? {})) {
                if (Object.hasOwn(labels, field) && Array.isArray(messages)) {
                    const codes = [
                        'rqRosterChanged',
                        'rqInterval',
                        'rqCoverage',
                        'rqPrivacy',
                    ] as const;
                    issues[field as keyof typeof labels] =
                        codes.find((key) => key === messages[0]) ?? 'rqInvalid';
                }
            }
        }
        throw new Invalid(
            Object.keys(issues).length
                ? issues
                : { form: failure(response.status) },
        );
    }
    async function submit(data: Terms, intent: Intent) {
        if (running.current) return;
        running.current = true;
        setBusy(true);
        try {
            let saved = previous.current?.saved ?? record;
            let result: ResponseData | undefined;
            if (intent === 'draft' || intent === 'open') {
                const input = JSON.stringify(data);
                let attempt = previous.current;
                if (!attempt || attempt.input !== input) {
                    attempt = { input, key: crypto.randomUUID(), base: saved };
                    previous.current = attempt;
                }
                // A failed second call can be retried against this exact draft.
                // A lost first response reuses its key and original target.
                const terms = { ...data, operation_id: attempt.key };
                const base = attempt.base;
                result =
                    attempt.saved ??
                    (await send(
                        base ? update(base.id) : store(),
                        base
                            ? { terms, version: base.version, confirmed: true }
                            : { terms },
                    ));
                attempt.saved = result;
                setLocked(true);
                saved = result;
            }
            if (saved && intent !== 'draft' && saved.status !== intent) {
                result = await send(transition(saved.id), {
                    status: intent,
                    version: saved.version,
                    confirmed: true,
                });
            }
            if (!result) throw new Invalid({ form: 'rqInvalid' });
            const url = result.manage ? show.url(result.id) : index.url();
            router.visit(url, {
                replace: true,
                preserveState: false,
                onSuccess: () => {
                    toast.success(
                        intent === 'draft'
                            ? t('rqSaved')
                            : t('rqTitle') + ' · ' + t(states[intent]),
                    );
                },
            });
        } catch (error) {
            report(
                error instanceof Invalid ? error.issues : { form: 'offline' },
            );
        } finally {
            running.current = false;
            setBusy(false);
        }
    }
    return { busy, submit, locked };
}
