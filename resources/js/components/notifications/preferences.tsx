import { useEffect, useRef, useState } from 'react';
import { ChevronDown } from 'lucide-react';
import { useCommunication } from '@/hooks/use-communication';
import { useLanguage } from '@/hooks/use-language';
import { preferences } from '@/routes/notifications';
import { inboxHeaders } from './use-inbox';

export const optional = {
    messages: 'msgTitle',
    marketplace: 'inboxMarketplace',
    bookings: 'inboxLessons',
    participation: 'inboxPeople',
} as const;
type Category = keyof typeof optional;
export type Options = Record<Category, boolean>;

export function Preferences({
    choices,
    reload,
}: {
    choices: Options;
    reload: () => void;
}) {
    const { t } = useLanguage();
    const { scope, refresh } = useCommunication();
    const [state, set] = useState<'busy' | 'saved' | 'failed'>();
    const [local, show] = useState<Options>();
    const current = useRef<AbortController | null>(null);
    useEffect(() => () => current.current?.abort(), []);
    useEffect(() => {
        if (!current.current) show(undefined);
    }, [choices]);
    async function toggle(category: Category, enabled: boolean) {
        if (current.current) return;
        const controller = new AbortController();
        current.current = controller;
        set('busy');
        try {
            const response = await fetch(preferences.url(), {
                method: 'PATCH',
                headers: inboxHeaders(scope),
                cache: 'no-store',
                redirect: 'error',
                signal: AbortSignal.any([
                    controller.signal,
                    AbortSignal.timeout(12000),
                ]),
                body: JSON.stringify({ preference: category, enabled }),
            });
            if (controller.signal.aborted) return;
            if (!response.ok) throw new Error();
            show({ ...choices, [category]: enabled });
            set('saved');
            refresh(true);
            reload();
        } catch {
            if (!controller.signal.aborted) set('failed');
        } finally {
            current.current = null;
        }
    }
    return (
        <details className="rounded-xl border bg-card px-[min(4vw,1.25rem)] py-1">
            <summary
                className="flex min-h-11 cursor-pointer items-center justify-between gap-2 font-bold text-link"
                data-test="notifications-preferences"
            >
                {t('inboxPreferences')}
                <ChevronDown aria-hidden className="size-4 shrink-0" />
            </summary>
            <fieldset
                className="min-w-0 space-y-2 py-3"
                aria-busy={state === 'busy'}
            >
                <legend className="text-sm text-muted-foreground">
                    {t('inboxRequired')}
                </legend>
                <div className="grid gap-2 md:grid-cols-2">
                    {(Object.keys(optional) as Category[]).map((key) => (
                        <label
                            key={key}
                            className="flex min-h-11 items-center gap-2 rounded-lg bg-muted px-3 font-medium"
                        >
                            <input
                                className="size-5 shrink-0 accent-primary"
                                type="checkbox"
                                data-test={'notification-' + key}
                                checked={(local ?? choices)[key]}
                                aria-disabled={state === 'busy'}
                                onChange={(event) =>
                                    void toggle(key, event.target.checked)
                                }
                            />
                            {t(optional[key])}
                        </label>
                    ))}
                </div>
                {state === 'failed' ? (
                    <p role="alert">{t('failed')}</p>
                ) : (
                    <p role="status">
                        {state &&
                            t(state === 'saved' ? 'inboxSaved' : 'loading')}
                    </p>
                )}
            </fieldset>
        </details>
    );
}
