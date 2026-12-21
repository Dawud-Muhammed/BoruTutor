import { requestHeaders } from '@/lib/http';
import { router, usePage } from '@inertiajs/react';
import { createContext, useContext, useEffect, useRef, useState } from 'react';
import type { PropsWithChildren } from 'react';
import { toast } from 'sonner';
import {
    isCompleteCatalog,
    isLocale,
    languages,
    regional,
    translator,
} from '@/lib/translations';
import type {
    Catalog as BaseCatalog,
    Locale,
    Translate,
} from '@/lib/translations';
import { update } from '@/routes/language';

type Catalog = BaseCatalog & {
    identity?: { locale: Locale; name: string; logoAlt: string } | null;
};
type Language = {
    identity?: Catalog['identity'];
    locale: Locale;
    savedLocale: Locale | null;
    changeLanguage: (locale: Locale) => void;
    t: Translate;
    format: ReturnType<typeof regional>;
};

const LanguageContext = createContext<Language | null>(null);

async function save(locale: Locale, scope: string): Promise<Catalog> {
    const response = await fetch(update.url(), {
        method: update().method,
        credentials: 'same-origin',
        redirect: 'error',
        headers: {
            'X-Language-Scope': scope,
            ...requestHeaders(),
        },
        body: JSON.stringify({ locale }),
    });
    if (!response.ok) throw new Error('Language update failed');
    const catalog: Catalog = await response.json();
    if (!isCompleteCatalog(catalog) || catalog.locale !== locale)
        throw new Error('Invalid language response');
    return catalog;
}

export function LanguageProvider({ children }: PropsWithChildren) {
    const {
        locale: initial,
        messages,
        auth,
        site,
        preview,
    } = usePage<{ site?: unknown; preview?: boolean }>().props;
    const [selected, setSelected] = useState<Catalog | null>(null);
    // A draft's locale is independent of the owner's saved preference.
    const [savedLocale, setSavedLocale] = useState<Locale | null>(
        preview ? null : initial,
    );
    // Back after a refresh can restore an older Inertia snapshot in a new provider.
    // SiteStatus refreshes public copy and interface labels together on site pages.
    useEffect(() => {
        if (!site && !selected && savedLocale && initial !== savedLocale) {
            router.reload({ only: ['locale', 'messages'] });
        }
    }, [initial, savedLocale, selected, site]);
    const catalog =
        !preview && selected ? selected : { locale: initial, messages };
    const { locale } = catalog;
    const format = regional(locale);
    const t = translator(catalog, format);
    const member = auth.user?.id;
    const cache = useRef(new Map<Locale, Catalog>());
    const channel = useRef<BroadcastChannel | null>(null);
    const submitting = useRef(false);
    const pending = useRef<Locale | null>(null);
    const saving = useRef(false);
    const committed = useRef<Catalog | null>(null);
    const [announcement, setAnnouncement] = useState('');

    useEffect(() => {
        document.documentElement.lang = locale;
        document.documentElement.dir = languages[locale].dir;
    }, [locale]);

    useEffect(() => {
        if (typeof BroadcastChannel === 'undefined') return;
        const tab = new BroadcastChannel(
            'borututor.language.' + (member ?? 'guest'),
        );
        channel.current = tab;
        tab.onmessage = ({ data }: { data: Catalog }) => {
            if (!isCompleteCatalog(data) || saving.current) return;
            cache.current.set(data.locale, data);
            committed.current = data;
            setSavedLocale(data.locale);
            setSelected(data);
        };
        return () => {
            tab.close();
            channel.current = null;
        };
    }, [member]);

    // Serialize writes and collapse queued choices. A slower earlier response
    // must never replace the most recent selection.
    async function flush() {
        if (saving.current || submitting.current || !navigator.onLine) return;
        saving.current = true;
        try {
            while (pending.current) {
                const next: Locale = pending.current;
                pending.current = null;
                try {
                    const result = await save(next, String(member ?? 'guest'));
                    committed.current = result;
                    cache.current.set(next, result);
                    if (pending.current) continue;
                    setSavedLocale(result.locale);
                    setSelected(result);
                    channel.current?.postMessage(result);
                    setAnnouncement(
                        translator(result, regional(next))('languageSaved', {
                            language: languages[next].native,
                        }),
                    );
                } catch {
                    if (!pending.current) {
                        if (committed.current)
                            setSavedLocale(committed.current.locale);
                        setSelected(committed.current);
                        toast.error(
                            <LanguageNotice message="languageFailed" />,
                            { id: 'language' },
                        );
                    }
                }
            }
        } finally {
            saving.current = false;
        }
    }

    useEffect(() => {
        const resume = () => {
            if (pending.current) void flush();
        };
        const start = router.on('start', (event) => {
            if (event.detail.visit.method !== 'get') submitting.current = true;
        });
        const finish = router.on('finish', (event) => {
            if (event.detail.visit.method !== 'get') {
                submitting.current = false;
                resume();
            }
        });
        window.addEventListener('online', resume);
        return () => {
            start();
            finish();
            window.removeEventListener('online', resume);
        };
    });

    function changeLanguage(next: Locale) {
        if (!isLocale(next) || (locale === next && !saving.current)) return;
        const cached = cache.current.get(next);
        if (!navigator.onLine) {
            if (!cached) {
                toast.error(<LanguageNotice message="offline" />, {
                    id: 'network',
                });
                return;
            }
            setSelected(cached);
        }
        pending.current = next;
        void flush();
    }

    return (
        <LanguageContext.Provider
            value={{
                locale,
                savedLocale,
                changeLanguage,
                t,
                format,
                identity:
                    !site && initial !== locale ? selected?.identity : null,
            }}
        >
            {children}
            <span className="sr-only" aria-live="polite" aria-atomic="true">
                {announcement}
            </span>
        </LanguageContext.Provider>
    );
}

function LanguageNotice({
    message,
}: {
    message: 'offline' | 'languageFailed';
}) {
    const { t } = useLanguage();
    return t(message);
}

export function useLanguage() {
    const language = useContext(LanguageContext);
    if (!language) throw new Error('LanguageProvider is missing.');
    return language;
}
