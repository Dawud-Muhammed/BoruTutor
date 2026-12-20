import { usePage } from '@inertiajs/react';
import {
    createContext,
    useContext,
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import type { PropsWithChildren } from 'react';
import { useLanguage } from '@/hooks/use-language';
import { calendars } from '@/lib/calendar';
import type { Calendar } from '@/lib/calendar';
import { requestHeaders } from '@/lib/http';
import { update } from '@/routes/preferences';

export type Appearance = 'light' | 'dark' | 'system';
export const sizes = [100, 125, 150, 175, 200] as const;
export const options = [
    'contrast',
    'reducedMotion',
    'spacing',
    'emphasizeLinks',
    'simplified',
] as const;
export type Preferences = Record<(typeof options)[number], boolean> & {
    appearance: Appearance;
    textSize: (typeof sizes)[number];
    calendar: Calendar;
};
export const defaults: Omit<Preferences, 'calendar'> = {
    appearance: 'system',
    textSize: 100,
    contrast: false,
    reducedMotion: false,
    spacing: false,
    emphasizeLinks: false,
    simplified: false,
};

type Display = {
    preferences: Preferences;
    appearance: Appearance;
    resolvedAppearance: 'light' | 'dark';
    change: (changes: Partial<Preferences>) => void;
    updateAppearance: (mode: Appearance) => void;
    saveConfirmed: (save: () => Promise<Preferences>) => Promise<void>;
    saving: boolean;
    saved: boolean;
    failed: boolean;
};

const Context = createContext<Display | null>(null);
const os =
    typeof window === 'undefined'
        ? null
        : window.matchMedia('(prefers-color-scheme: dark)');
function subscribe(cb: () => void) {
    os?.addEventListener('change', cb);
    return () => os?.removeEventListener('change', cb);
}
export function validPreferences(
    value: Preferences | undefined,
): value is Preferences {
    return (
        !!value &&
        ['light', 'dark', 'system'].includes(value.appearance) &&
        calendars.includes(value.calendar) &&
        sizes.includes(value.textSize) &&
        options.every((key) => typeof value[key] === 'boolean')
    );
}

function paint(p: Preferences, dark: boolean) {
    const root = document.documentElement;
    root.classList.toggle('dark', dark);
    root.style.colorScheme = dark ? 'dark' : 'light';
    root.style.fontSize = p.textSize + '%';
    root.dataset.textSize = String(p.textSize);
    root.dataset.appearance = p.appearance;
    root.dataset.calendar = p.calendar;
    for (const key of options) root.dataset[key] = String(p[key]);
}

export function AppearanceProvider({ children }: PropsWithChildren) {
    const { auth, preferences: initial } = usePage().props;
    const { t } = useLanguage();
    const scope = String(auth.user?.id ?? 'guest');
    const [preferences, setPreferences] = useState(initial);
    const committed = useRef(initial);
    const pending = useRef<Partial<Preferences> | null>(null);
    const running = useRef(false);
    const connection = useRef<BroadcastChannel | null>(null);
    const [state, setState] = useState<'idle' | 'saving' | 'saved' | 'failed'>(
        'idle',
    );
    const osDark = useSyncExternalStore(
        subscribe,
        () => os?.matches ?? false,
        () => false,
    );
    const dark =
        preferences.appearance === 'dark' ||
        (preferences.appearance === 'system' && osDark);
    useLayoutEffect(() => paint(preferences, dark), [preferences, dark]);
    useEffect(() => {
        if (typeof BroadcastChannel === 'undefined') return;
        const channel = new BroadcastChannel('borututor.display.' + scope);
        connection.current = channel;
        channel.onmessage = ({ data }: { data: Preferences }) => {
            if (validPreferences(data) && !running.current) {
                committed.current = data;
                setPreferences({ ...data, ...pending.current });
            }
        };
        return () => {
            connection.current = null;
            channel.close();
        };
    }, [scope]);

    function acceptSaved(saved: Preferences) {
        if (!validPreferences(saved)) return;
        committed.current = saved;
        setPreferences({ ...saved, ...pending.current });
        connection.current?.postMessage(saved);
        if (!pending.current) setState('saved');
    }

    async function locked(work: () => Promise<void>) {
        // Serialize saves across tabs where Web Locks are available, including
        // the response and broadcast, to avoid publishing an older snapshot.
        if (navigator.locks) {
            await navigator.locks.request('borututor.display.' + scope, work);
        } else {
            await work();
        }
    }

    function saveConfirmed(save: () => Promise<Preferences>) {
        return locked(async () => acceptSaved(await save()));
    }

    async function flush() {
        if (running.current) return;
        running.current = true;
        try {
            while (pending.current) {
                const changes: Partial<Preferences> = pending.current;
                pending.current = null;
                try {
                    const response = await fetch(update.url(), {
                        method: update().method.toUpperCase(),
                        credentials: 'same-origin',
                        redirect: 'error',
                        headers: {
                            ...requestHeaders(),
                            'X-Preference-Scope': scope,
                        },
                        body: JSON.stringify(changes),
                    });
                    if (!response.ok) throw new Error();
                    const result: { preferences: Preferences } =
                        await response.json();
                    if (!validPreferences(result.preferences))
                        throw new Error();
                    acceptSaved(result.preferences);
                } catch {
                    setPreferences({
                        ...committed.current,
                        ...(pending.current as Partial<Preferences> | null),
                    });
                    if (!pending.current) setState('failed');
                }
            }
        } finally {
            running.current = false;
        }
    }
    function change(changes: Partial<Preferences>) {
        setPreferences((current) => ({ ...current, ...changes }));
        pending.current = { ...pending.current, ...changes };
        setState('saving');
        void locked(flush);
    }
    const { appearance } = preferences;
    return (
        <Context.Provider
            value={{
                appearance,
                preferences,
                resolvedAppearance: dark ? 'dark' : 'light',
                change,
                updateAppearance: (mode) => change({ appearance: mode }),
                saveConfirmed,
                saving: state === 'saving',
                saved: state === 'saved',
                failed: state === 'failed',
            }}
        >
            {state === 'failed' && (
                <p
                    role="alert"
                    className="px-4 py-2 text-center text-destructive-foreground"
                >
                    {t('preferencesError')}
                </p>
            )}
            {children}
            <span role="status" className="sr-only">
                {state === 'saved' ? t('preferencesSaved') : ''}
            </span>
        </Context.Provider>
    );
}

export function useAppearance() {
    const state = useContext(Context);
    if (!state) throw new Error('AppearanceProvider is missing.');
    return state;
}
