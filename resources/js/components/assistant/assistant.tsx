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
import { useLauncher } from './use-launcher';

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

    useLauncher(trigger);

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
                                className="relative z-30 size-[56px] rounded-full border border-primary bg-primary text-primary-foreground shadow-[var(--shadow-floating)]"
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
                {open && (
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
                )}
            </DialogContent>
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
