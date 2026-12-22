import { CommunicationProvider } from '@/hooks/use-communication';
import { SiteFooter, SiteStatus } from '@/components/site/chrome';
import { useSite } from '@/components/site/site';
import LocalAi from '@/components/local-ai';
import Assistant from '@/components/assistant/assistant';
import type { PropsWithChildren } from 'react';
import { usePage } from '@inertiajs/react';
import { AppearanceProvider } from '@/hooks/use-appearance';
import { useBrandMetadata } from '@/hooks/use-branding';
import { useDialogViewport } from '@/hooks/use-dialog-viewport';
import { useNavigationFocus } from '@/hooks/use-navigation-focus';
import AppHeader from '@/components/app-header';
import RequestFeedback from '@/components/shared/request-feedback';
import { Toaster } from '@/components/ui/sonner';
import { LanguageProvider, useLanguage } from '@/hooks/use-language';
import WorkspaceNavigation from '@/components/workspace/navigation';
import { useWorkspace } from '@/hooks/use-workspace';

function Shell({ children }: PropsWithChildren) {
    const { workspace } = usePage().props;
    const { site, preview } = useSite();
    useWorkspace();
    useBrandMetadata();
    const { t } = useLanguage();
    return (
        <div
            className={
                site
                    ? 'site-shell flex min-h-svh flex-col'
                    : workspace
                      ? 'flex min-h-svh flex-col bg-muted'
                      : 'flex min-h-svh flex-col'
            }
        >
            <a className="sr-only focus:not-sr-only focus:p-4" href="#main">
                {t('skip')}
            </a>
            <AppHeader />
            {site && <SiteStatus />}
            {!preview && <LocalAi />}
            <RequestFeedback />
            <div className="flex flex-1">
                {workspace && !site && <WorkspaceNavigation />}
                <main
                    id="main"
                    tabIndex={-1}
                    className="flex min-w-0 flex-1 flex-col"
                >
                    {workspace?.notice && (
                        <div
                            role="status"
                            className="border-b bg-card px-5 py-3 text-center text-sm font-semibold text-link"
                        >
                            {t(workspace.notice)}
                        </div>
                    )}
                    {children}
                </main>
            </div>
            {site && <SiteFooter />}
            {!preview && <Assistant />}
        </div>
    );
}

export default function AppLayout({ children }: PropsWithChildren) {
    useNavigationFocus();
    useDialogViewport();
    const { auth } = usePage().props;
    return (
        <LanguageProvider key={auth.user?.id ?? 'guest'}>
            <AppearanceProvider>
                <CommunicationProvider>
                    <Shell>{children}</Shell>
                </CommunicationProvider>
                <Toaster />
            </AppearanceProvider>
        </LanguageProvider>
    );
}
