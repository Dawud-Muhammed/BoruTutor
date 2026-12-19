import type { Locale } from '@/lib/translations';
import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            locale: Locale;
            errorTranslations: Record<Locale, string>[];
            [key: string]: unknown;
        };
    }
}
