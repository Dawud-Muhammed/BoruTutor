import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import { bridgeHistoryReturn } from './use-result-focus';
import { useLanguage } from '@/hooks/use-language';
import { version as currentVersion } from '@/routes/workspace';
import { dashboard } from '@/routes';

const refreshKey = 'borututor.access.changed';
const focusKey = 'borututor.discovery.focus';

// Register before Inertia initializes. Both listeners target window, so
// calling stopImmediatePropagation from a later effect can be too late to
// prevent the snapshot loading its scripts while the fresh page is fetched.
type HistoryChange = PopStateEvent | PageTransitionEvent;
let restoreWorkspace: ((event: HistoryChange) => void) | undefined;
function restoreBeforeInertia(event: HistoryChange) {
    restoreWorkspace?.(event);
}
if (typeof window !== 'undefined') {
    window.addEventListener('popstate', restoreBeforeInertia, true);
    window.addEventListener('pageshow', restoreBeforeInertia, true);
}

function returnToDashboard() {
    document.documentElement.style.visibility = 'hidden';
    try {
        sessionStorage.setItem(refreshKey, '1');
    } finally {
        window.location.replace(dashboard.url());
    }
}

export function useWorkspace() {
    const { workspace } = usePage().props;
    const { t } = useLanguage();
    const version = workspace?.version;
    const sensitive =
        workspace?.ready &&
        (workspace.category !== 'member' || workspace.activities.length > 1);
    useEffect(() => {
        try {
            // Consume the focus request only in the fresh document. The hidden
            // Inertia shell can briefly render again while reload is pending.
            if (
                document.documentElement.style.visibility !== 'hidden' &&
                sessionStorage.getItem(focusKey)
            ) {
                sessionStorage.removeItem(focusKey);
                if (document.activeElement === document.body)
                    document
                        .getElementById('main')
                        ?.focus({ preventScroll: true });
            }
            if (sessionStorage.getItem(refreshKey)) {
                sessionStorage.removeItem(refreshKey);
                toast(t(workspace ? 'accessUpdated' : 'expired'));
            }
        } catch {
            // Storage is optional. Authorization doesn't depend on this notice.
        }
    }, [t, workspace]);
    const authenticated = !!workspace;
    useEffect(() => {
        // A saved snapshot may predate a change to private data or access.
        function restore(event: HistoryChange) {
            // Native skip links and error anchors do not restore an Inertia snapshot.
            if ('state' in event && event.state === null) return;
            if ('persisted' in event && !event.persisted) return;
            const publicSearch =
                window.location.pathname === '/' ||
                /^\/(?:tutors|find-work)(?:\/|$)/.test(
                    window.location.pathname,
                );
            const refreshOnReturn =
                publicSearch ||
                /^\/(?:requests|saved-work|messages|agreements|bookings|tutor\/payout|settings\/security)(?:\/|$)/.test(
                    window.location.pathname,
                );
            if (!authenticated && !refreshOnReturn) return;
            if (
                !sensitive &&
                !refreshOnReturn &&
                window.location.pathname !== '/saved-tutors' &&
                !window.location.pathname.startsWith('/groups/') &&
                ![
                    '/profile',
                    '/profile/tutor',
                    '/profile/preview',
                    '/notifications',
                    '/settings/profile',
                    '/settings/support',
                    '/settings/appearance',
                    '/dashboard',
                    '/family',
                    '/groups',
                    '/observation',
                ].includes(window.location.pathname)
            )
                return;
            event.stopImmediatePropagation();
            document.documentElement.style.visibility = 'hidden';
            bridgeHistoryReturn();
            if (publicSearch) {
                try {
                    sessionStorage.setItem(focusKey, '1');
                } catch {
                    // A blocked storage area must never prevent the reload.
                }
            }
            window.location.reload();
        }
        restoreWorkspace = restore;
        return () => {
            if (restoreWorkspace === restore) restoreWorkspace = undefined;
        };
    }, [authenticated, sensitive]);
    useEffect(() => {
        if (!sensitive || !version) return;
        const controller = new AbortController();
        let pending = false;
        async function check() {
            if (pending || document.hidden) return;
            pending = true;
            try {
                const response = await fetch(currentVersion.url(), {
                    signal: controller.signal,
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                if (controller.signal.aborted) return;
                if (
                    [401, 403, 419].includes(response.status) ||
                    response.redirected
                )
                    returnToDashboard();
                if (!response.ok) return;
                const current: { version: string } = await response.json();
                if (!controller.signal.aborted && current.version !== version)
                    returnToDashboard();
            } catch {
                // Offline changes are rechecked on reconnect and on every operation.
            } finally {
                pending = false;
            }
        }
        const timer = window.setInterval(check, 15000);
        window.addEventListener('focus', check);
        document.addEventListener('visibilitychange', check);
        window.addEventListener('online', check);
        const refused = router.on('httpException', (event) => {
            if ([401, 403, 404, 419].includes(event.detail.response.status)) {
                event.preventDefault();
                returnToDashboard();
            }
        });
        return () => {
            refused();
            controller.abort();
            window.clearInterval(timer);
            window.removeEventListener('focus', check);
            document.removeEventListener('visibilitychange', check);
            window.removeEventListener('online', check);
        };
    }, [sensitive, version]);
}
