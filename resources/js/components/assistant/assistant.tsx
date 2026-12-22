import { usePage } from '@inertiajs/react';
import { MessageCircle, Sparkles } from 'lucide-react';
import { Component, lazy, Suspense, useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useBranding } from '@/hooks/use-branding';
import { useLanguage } from '@/hooks/use-language';
import type { Resume } from './transport';

const Panel = lazy(() => import('./panel'));
let previousAccess: string | undefined;

class AssistantBoundary extends Component<{
    fallback: ReactNode;
    children: ReactNode;
}> {
    state = { failed: false };
    static getDerivedStateFromError() {
        return { failed: true };
    }
    render() {
        return this.state.failed ? this.props.fallback : this.props.children;
    }
}

function Launcher() {
    const { logo } = useBranding();
    const { t } = useLanguage();
    const {
        ai: { mode },
    } = usePage().props;
    const [open, setOpen] = useState(false);
    const [resume, setResume] = useState<Resume>();
    const trigger = useRef<HTMLButtonElement>(null);
    const modeLabel =
        mode === 'test' || mode === 'demo'
            ? 'aiSimulated'
            : mode === 'developer' ||
                mode === 'verification' ||
                mode === 'production'
              ? 'aiLive'
              : 'aiUnavailable';

    useEffect(() => {
        const button = trigger.current;
        if (!button) return;
        let frame = 0;
        // Float in a free corner. Fall back to the reserved space after the page
        // when a narrow viewport leaves no room around interactive controls.
        function position() {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => {
                if (!button || document.querySelector('[role=dialog]')) return;
                const boxes = Array.from(
                    document.querySelectorAll(
                        'a,button,input,select,textarea,summary,[tabindex="0"],:focus,main :is(p,h1,h2,h3,label,.find-card)',
                    ),
                )
                    .filter((item) => item !== button)
                    .map((item) => item.getBoundingClientRect());
                const bottom = window.innerHeight - 16;
                const left = [window.innerWidth - 72, 16].find((x) =>
                    boxes.every(
                        (rect) =>
                            rect.width < 2 ||
                            rect.right <= x ||
                            rect.left >= x + 56 ||
                            rect.bottom <= bottom - 56 ||
                            rect.top >= bottom,
                    ),
                );
                button.style.position =
                    left === undefined ? 'relative' : 'fixed';
                button.style.bottom = left === undefined ? 'auto' : '16px';
                button.style.left = left === undefined ? '' : left + 'px';
            });
        }
        const observer = new ResizeObserver(position);
        observer.observe(document.body);
        // A live list can replace buttons without resizing the document,
        // especially when the navigation rail is taller than the results.
        const workspace = document
            .querySelector('main [data-live-workspace]')
            ?.closest('.workspace-page');
        const changes = new MutationObserver(position);
        if (workspace) {
            observer.observe(workspace);
            changes.observe(workspace, { childList: true, subtree: true });
        }
        position();
        window.addEventListener('scroll', position, { passive: true });
        window.addEventListener('resize', position);
        document.addEventListener('focusin', position);
        return () => {
            observer.disconnect();
            changes.disconnect();
            window.removeEventListener('scroll', position);
            window.removeEventListener('resize', position);
            document.removeEventListener('focusin', position);
            cancelAnimationFrame(frame);
        };
    }, []);

    useEffect(() => {
        function clear() {
            setResume(undefined);
            setOpen(false);
        }
        function visibility() {
            if (document.hidden) clear();
        }
        const channel =
            typeof BroadcastChannel === 'undefined'
                ? null
                : new BroadcastChannel('borututor.assistant.reset');
        if (channel) channel.onmessage = clear;
        document.addEventListener('visibilitychange', visibility);
        window.addEventListener('pagehide', clear);
        window.addEventListener('popstate', clear);
        return () => {
            channel?.close();
            document.removeEventListener('visibilitychange', visibility);
            window.removeEventListener('pagehide', clear);
            window.removeEventListener('popstate', clear);
        };
    }, []);

    useEffect(() => {
        const viewport = window.visualViewport;
        const dialog = document.querySelector<HTMLElement>(
            '[data-testid=assistant-panel]',
        );
        if (!open || !viewport || !dialog) return;
        const fitKeyboard = () => {
            // Mobile keyboards can shrink the visual viewport without changing dvh.
            const shifted =
                viewport.scale === 1 && viewport.height < window.innerHeight;
            dialog.style.height = shifted
                ? Math.max(1, viewport.height - 24) + 'px'
                : '';
            dialog.style.top = shifted
                ? viewport.offsetTop + viewport.height / 2 + 'px'
                : '';
            dialog.style.translate = shifted ? '-50% -50%' : '';
            dialog.style.left = shifted ? '50%' : '';
        };
        fitKeyboard();
        viewport.addEventListener('resize', fitKeyboard);
        viewport.addEventListener('scroll', fitKeyboard);
        return () => {
            viewport.removeEventListener('resize', fitKeyboard);
            viewport.removeEventListener('scroll', fitKeyboard);
        };
    }, [open]);

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);
                if (!value) setResume(undefined);
            }}
        >
            <div className="flex h-20 min-h-[88px] items-center justify-end bg-background px-4">
                <Tooltip>
                    <TooltipTrigger asChild>
                        <DialogTrigger asChild>
                            <Button
                                type="button"
                                ref={trigger}
                                data-testid="assistant-open"
                                aria-label={t('aiOpen')}
                                size="icon"
                                className="bottom-4 z-30 size-[56px] rounded-full border border-input bg-primary text-primary-foreground shadow-lg"
                            >
                                <MessageCircle aria-hidden className="size-7" />
                                <Sparkles
                                    aria-hidden
                                    className="absolute size-3"
                                />
                            </Button>
                        </DialogTrigger>
                    </TooltipTrigger>
                    <TooltipContent align="end" className="max-w-[85vw]">
                        {t('aiOpen')}
                    </TooltipContent>
                </Tooltip>
            </div>
            {open && (
                <DialogContent
                    data-testid="assistant-panel"
                    className="assistant-dialog h-[min(48rem,calc(100dvh-24px))] grid-rows-[auto_minmax(0,1fr)] gap-3 bg-assistant sm:top-auto sm:right-5 sm:bottom-5 sm:left-auto sm:max-w-[30rem] sm:translate-x-0 sm:translate-y-0"
                    onOpenAutoFocus={(event) => {
                        event.preventDefault();
                        document.getElementById('assistant-title')?.focus();
                    }}
                >
                    <div className="assistant-heading flex items-center gap-2">
                        <img alt="" src={logo} className="size-9 shrink-0" />
                        <div className="min-w-0">
                            <DialogTitle>
                                <span id="assistant-title" tabIndex={-1}>
                                    {t('aiTitle')}
                                </span>
                            </DialogTitle>
                            <p
                                data-testid="assistant-mode"
                                className="text-sm font-semibold text-link"
                            >
                                {t(modeLabel)}
                            </p>
                        </div>
                    </div>
                    <DialogDescription className="sr-only">
                        {t('aiPrivacy')}
                    </DialogDescription>
                    <AssistantBoundary
                        fallback={<p role="alert">{t('aiProblem')}</p>}
                    >
                        <Suspense
                            fallback={<p role="status">{t('loading')}</p>}
                        >
                            <Panel
                                resume={resume}
                                minimize={(snapshot) => {
                                    setResume(snapshot);
                                    setOpen(false);
                                }}
                                close={() => {
                                    setResume(undefined);
                                    setOpen(false);
                                }}
                            />
                        </Suspense>
                    </AssistantBoundary>
                </DialogContent>
            )}
        </Dialog>
    );
}

export default function Assistant() {
    const {
        props: { ai },
        component,
    } = usePage();
    // Invalidate other tabs even when logout or revocation hides this launcher.
    useEffect(() => {
        if (!ai.scope || typeof BroadcastChannel === 'undefined') return;
        const access = ai.scope + '/' + String(ai.assistant);
        if (previousAccess === access) return;
        previousAccess = access;
        const channel = new BroadcastChannel('borututor.assistant.reset');
        channel.postMessage(null);
        channel.close();
    }, [ai.scope, ai.assistant]);
    return ai.assistant ? <Launcher key={ai.scope + component} /> : null;
}
