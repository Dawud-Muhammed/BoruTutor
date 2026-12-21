import { createInertiaApp } from '@inertiajs/react';
import { TooltipProvider } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

void createInertiaApp({
    title: (title) => {
        const appName =
            (typeof document !== 'undefined' &&
                document.querySelector<HTMLMetaElement>(
                    'meta[name="application-name"]',
                )?.content) ||
            import.meta.env.VITE_APP_NAME ||
            'BoruTutor';
        return title && title !== appName ? title + ' - ' + appName : appName;
    },
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return [AppLayout, AuthLayout];
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return <TooltipProvider delayDuration={0}>{app}</TooltipProvider>;
    },
    progress: {
        color: 'var(--blue)',
    },
});
