import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';

type Target = {
    index: number;
    top: number;
    kind: string;
    at: number;
};

// Inertia enqueues its own scroll restoration before its initial navigation
// event. Wait for that frame even when the newly loaded fonts are cached.
const restored =
    typeof window === 'undefined'
        ? Promise.resolve()
        : new Promise<void>((resolve) => {
              const unsubscribe = router.on('navigate', () => {
                  unsubscribe();
                  requestAnimationFrame(() => resolve());
              });
          });

const key = 'borututor.returnPosition';
const links = () =>
    Array.from(
        document.querySelectorAll<HTMLAnchorElement>(
            'main a[data-test="find-profile"], main a[data-test="work-detail"], main a[data-test="work-send"]',
        ),
    );

let origin:
    | { url: string; viewer?: number; href: string; target: Target }
    | undefined;

export function rememberResult(
    url: string,
    viewer: number | undefined,
    href: string,
    kind: string,
) {
    const index = links().findIndex(
        (a) => a.pathname === href && a.dataset.test === kind,
    );
    origin =
        index < 0
            ? undefined
            : {
                  url,
                  viewer,
                  href,
                  target: { index, kind, top: window.scrollY, at: Date.now() },
              };
}

// Back/Forward forces a new server-authorized document. Bridge that reload
// with a short-lived position only. No account, ID, URL or criteria in storage.
export function bridgeHistoryReturn() {
    try {
        sessionStorage.removeItem(key);
        if (origin?.url === location.pathname + location.search)
            sessionStorage.setItem(
                key,
                JSON.stringify({ ...origin.target, at: Date.now() }),
            );
    } catch {
        // Private browsing can disable storage.
    }
}

function historyTarget(): Target | undefined {
    try {
        const raw = sessionStorage.getItem(key);
        sessionStorage.removeItem(key);
        if (!raw) return;
        const target = JSON.parse(raw) as Target;
        if (
            Number.isInteger(target.index) &&
            Number.isFinite(target.top) &&
            Math.abs(Date.now() - target.at) < 15000
        )
            return target;
    } catch {
        // Keep default navigation and focus.
    }
}

export function useResultFocus() {
    const {
        url,
        props: { auth },
    } = usePage();
    const viewer = auth.user?.id;
    useEffect(() => {
        let gone = false;
        // Let Inertia reset the page and the fonts determine the row heights.
        void Promise.all([document.fonts.ready, restored]).then(() =>
            requestAnimationFrame(() => {
                if (gone) return;
                const target = historyTarget();
                const same =
                    origin?.url === url && origin.viewer === viewer
                        ? origin
                        : undefined;
                origin = undefined;
                const wanted = same?.target ?? target;
                if (!wanted) return;
                const focused = document.activeElement;
                if (
                    focused &&
                    focused !== document.body &&
                    !focused.matches('main, main h1')
                )
                    return;
                const cards = links();
                const link = same
                    ? cards.find(
                          (a) =>
                              a.pathname === same.href &&
                              a.dataset.test === wanted.kind,
                      )
                    : cards[wanted.index];
                if (!link || link.dataset.test !== wanted.kind) return;
                window.scrollTo({ top: wanted.top, behavior: 'instant' });
                link.focus({ preventScroll: true });
                const box = link.getBoundingClientRect();
                if (box.top < 0 || box.bottom > window.innerHeight)
                    link.scrollIntoView({
                        block: 'center',
                        behavior: 'instant',
                    });
            }),
        );
        return () => {
            gone = true;
        };
    }, [url, viewer]);
}
