import { useEffect } from 'react';

// A mobile keyboard can cover a fixed dialog without changing 100dvh.
// Share the visible bounds with Radix portals. Leave pinch zoom to the browser.
export function useDialogViewport() {
    useEffect(() => {
        const viewport = window.visualViewport;
        if (!viewport) return;
        const root = document.documentElement;
        let frame = 0;
        let height = viewport.height;
        function reset() {
            cancelAnimationFrame(frame);
            root.removeAttribute('data-keyboard');
            root.style.removeProperty('--viewport-top');
            root.style.removeProperty('--viewport-height');
        }
        function fit() {
            if (
                !viewport ||
                viewport.scale !== 1 ||
                viewport.height + 1 >= window.innerHeight
            ) {
                reset();
                return;
            }
            root.setAttribute('data-keyboard', '');
            root.style.setProperty('--viewport-top', viewport.offsetTop + 'px');
            root.style.setProperty('--viewport-height', viewport.height + 'px');
        }
        function resize() {
            if (!viewport) return;
            const shrinking = viewport.height < height;
            height = viewport.height;
            fit();
            if (
                viewport.scale !== 1 ||
                (!shrinking && !root.hasAttribute('data-keyboard'))
            )
                return;
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => {
                const field = document.activeElement;
                if (
                    field instanceof HTMLElement &&
                    field.closest(
                        '[data-slot="dialog-content"], [data-slot="sheet-content"]',
                    )
                ) {
                    field.scrollIntoView({
                        block: 'nearest',
                        inline: 'nearest',
                        behavior: 'instant',
                    });
                } else if (
                    field instanceof HTMLElement &&
                    field.matches('input, textarea, [contenteditable=true]')
                ) {
                    // Some keyboards shrink the layout viewport as well.
                    // Move only an obscured field and never interrupt zoom.
                    const bounds = field.getBoundingClientRect();
                    const top = viewport.offsetTop;
                    if (
                        bounds.top < top ||
                        bounds.bottom > top + viewport.height
                    ) {
                        field.scrollIntoView({
                            block: 'center',
                            inline: 'nearest',
                            behavior: 'instant',
                        });
                        const edge =
                            field.getBoundingClientRect().bottom -
                            (top + viewport.height);
                        if (edge > 0)
                            window.scrollBy({
                                top: edge + 8,
                                behavior: 'instant',
                            });
                    }
                }
            });
        }
        fit();
        viewport.addEventListener('resize', resize);
        viewport.addEventListener('scroll', fit);
        return () => {
            viewport.removeEventListener('resize', resize);
            viewport.removeEventListener('scroll', fit);
            reset();
        };
    }, []);
}
