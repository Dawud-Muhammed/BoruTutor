import { usePage } from '@inertiajs/react';
import { createContext, useContext, useState } from 'react';
import type { PropsWithChildren } from 'react';
import { messages } from '@/lib/translations';
import type { Locale } from '@/lib/translations';

type Language = {
    locale: Locale;
    changeLanguage: (locale: Locale) => void;
    t: (key: keyof typeof messages) => string;
    translateError: (message: string) => string;
};

const LanguageContext = createContext<Language | null>(null);

export function LanguageProvider({ children }: PropsWithChildren) {
    const { locale: initial, errorTranslations } = usePage().props;
    const [locale, setLocale] = useState(initial);
    const changeLanguage = (language: Locale) => {
        document.cookie = `locale=${language};max-age=31536000;path=/;SameSite=Lax`;
        document.documentElement.lang = language;
        setLocale(language);
    };
    const t = (key: keyof typeof messages) =>
        messages[key][locale === 'am' ? 1 : 0];
    const translateError = (message: string) =>
        errorTranslations.find(
            (pair) => pair.en === message || pair.am === message,
        )?.[locale] ?? message;
    return (
        <LanguageContext.Provider
            value={{ locale, changeLanguage, t, translateError }}
        >
            {children}
        </LanguageContext.Provider>
    );
}

export function useLanguage() {
    const language = useContext(LanguageContext);
    if (!language) {
        throw new Error('LanguageProvider is missing.');
    }
    return language;
}
