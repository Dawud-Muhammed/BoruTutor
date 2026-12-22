import { useLayoutEffect } from 'react';
import type { RefObject } from 'react';

const protectedContent =
    'a, button, input, select, textarea, summary, [tabindex="0"], p, h1, h2, h3, label, .workspace-nav, .find-card, [data-sonner-toast]';

// Use the reserved space after the page when neither corner is free. Only
// measure visible elements while scrolling, even on long review screens.
export function useLauncher(trigger: RefObject<HTMLButtonElement | null>) {
    useLayoutEffect(() => {
        const button = trigger.current;
        if (!button) return;
        const viewport = window.visualViewport;
        let frame = 0;
        let changed = true;
        const tracked = new Set<Element>();
        const visible = new Set<Element>();

        // A breakpoint can reveal a whole navigation rail before the
        // intersection callback runs. Measure the new layout on that frame.
        function layout() {
            changed = true;
            position();
        }

        function position() {
            if (frame) return;
            frame = requestAnimationFrame(() => {
                frame = 0;
                if (!button || document.querySelector('[role=dialog]')) return;
                const size = button.offsetWidth;
                const gutter = 16;
                const bottom = window.innerHeight - gutter;
                const typing =
                    viewport && viewport.height < window.innerHeight - 80;
                const boxes = Array.from(changed ? tracked : visible, (el) =>
                    el.getBoundingClientRect(),
                );
                changed = false;
                const x = typing
                    ? undefined
                    : [
                          document.documentElement.clientWidth - gutter - size,
                          gutter,
                      ].find((left) =>
                          boxes.every(
                              (rect) =>
                                  rect.width < 2 ||
                                  rect.right <= left - 4 ||
                                  rect.left >= left + size + 4 ||
                                  rect.bottom <= bottom - size - 4 ||
                                  rect.top >= bottom + 4,
                          ),
                      );
                button.style.position = x === undefined ? 'relative' : 'fixed';
                button.style.bottom = x === undefined ? 'auto' : gutter + 'px';
                button.style.left = x === undefined ? '' : x + 'px';
            });
        }

        const intersections = new IntersectionObserver((entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting && entry.target.isConnected)
                    visible.add(entry.target);
                else visible.delete(entry.target);
            }
            position();
        });

        function register(node: Node, entering: boolean) {
            if (!(node instanceof Element)) return;
            const targets = Array.from(node.querySelectorAll(protectedContent));
            if (node.matches(protectedContent)) targets.push(node);
            for (const target of targets) {
                if (target === button) continue;
                if (entering) {
                    tracked.add(target);
                    intersections.observe(target);
                } else {
                    intersections.unobserve(target);
                    tracked.delete(target);
                    visible.delete(target);
                }
            }
        }

        register(document.body, true);
        const changes = new MutationObserver((records) => {
            for (const record of records) {
                for (const node of record.removedNodes) register(node, false);
                for (const node of record.addedNodes) register(node, true);
            }
            layout();
        });
        changes.observe(document.body, { childList: true, subtree: true });
        const observer = new ResizeObserver(layout);
        observer.observe(document.body);
        const main = document.getElementById('main');
        if (main) observer.observe(main);
        window.addEventListener('scroll', position, {
            capture: true,
            passive: true,
        });
        window.addEventListener('resize', layout);
        viewport?.addEventListener('resize', layout);
        document.addEventListener('focusin', layout);
        return () => {
            observer.disconnect();
            changes.disconnect();
            intersections.disconnect();
            window.removeEventListener('scroll', position, true);
            window.removeEventListener('resize', layout);
            viewport?.removeEventListener('resize', layout);
            document.removeEventListener('focusin', layout);
            cancelAnimationFrame(frame);
        };
    }, [trigger]);
}
