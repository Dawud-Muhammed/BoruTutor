import LocalAi from '@/components/local-ai';
import Assistant from '@/components/assistant/assistant';
import type { PropsWithChildren } from 'react';
import { usePage } from '@inertiajs/react';
import { AppearanceProvider } from '@/hooks/use-appearance';
import { useNavigationFocus } from '@/hooks/use-navigation-focus';
import AppHeader from '@/components/app-header';
import RequestFeedback from '@/components/shared/request-feedback';
import { Toaster } from '@/components/ui/sonner';
import { LanguageProvider, useLanguage } from '@/hooks/use-language';
import { cn } from '@/lib/utils';

function Shell({ children }: PropsWithChildren) {
    const { component } = usePage();
    const { t } = useLanguage();
    return (
        <div
            className={cn(
                'flex min-h-svh flex-col',
                (component.startsWith('settings/') ||
                    component === 'dashboard') &&
                    'bg-muted',
            )}
        >
            <a className="sr-only focus:not-sr-only focus:p-4" href="#main">
                {t('skip')}
            </a>
            <AppHeader />
            <LocalAi />
            <RequestFeedback />
            <main id="main" tabIndex={-1} className="flex flex-1 flex-col">
                {children}
            </main>
            <Assistant />
        </div>
    );
}

export default function AppLayout({ children }: PropsWithChildren) {
    useNavigationFocus();
    const { auth } = usePage().props;
    return (
        <LanguageProvider key={auth.user?.id ?? 'guest'}>
            <AppearanceProvider>
                <Shell>{children}</Shell>
                <Toaster />
            </AppearanceProvider>
        </LanguageProvider>
    );
}
