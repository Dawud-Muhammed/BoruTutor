import { useEffect, useRef } from 'react';
import { usePage } from '@inertiajs/react';

// Focusing the new heading also announces the change. In-place visits preserve focus.
export function useNavigationFocus() {
    const { url } = usePage();
    const path = url.split(/[?#]/)[0];
    const previous = useRef(path);
    useEffect(() => {
        if (previous.current === path) return;
        previous.current = path;
        const frame = requestAnimationFrame(() => {
            if (document.querySelector('[role=dialog][data-state=open]'))
                return;
            const target =
                document.querySelector<HTMLElement>(
                    path.startsWith('/settings/') ? '#main h2' : '#main h1',
                ) ?? document.getElementById('main');
            if (!target) return;
            target.tabIndex = -1;
            target.focus({ preventScroll: true });
            const rect = target.getBoundingClientRect();
            if (rect.bottom < 0 || rect.top >= window.innerHeight)
                target.scrollIntoView({ block: 'start' });
        });
        return () => cancelAnimationFrame(frame);
    }, [path]);
}
