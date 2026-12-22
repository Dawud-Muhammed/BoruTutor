import type { Workspace } from '@/types/workspace';
import type { Catalog, Locale, Variants } from '@/lib/translations';
import type { Preferences } from '@/hooks/use-appearance';
import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            workspace: Workspace | null;
            name: string;
            lessonLimits: { maxLessons: number; maxMinutes: number };
            unreadCount: number;
            ai: {
                scope: string;
                assistant: boolean;
                translation: boolean;
                siteTranslation: boolean;
                profileTranslation: boolean;
                fake: boolean;
                mode:
                    | 'disabled'
                    | 'test'
                    | 'demo'
                    | 'developer'
                    | 'verification'
                    | 'production';
                canActivate: boolean;
                active: boolean;
            };
            preferences: Preferences;
            auth: Auth;
            locale: Locale;
            messages: Catalog['messages'];
            errorTranslations: Record<string, Variants>;
            [key: string]: unknown;
        };
    }
}
