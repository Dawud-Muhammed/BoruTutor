import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useLanguage } from '@/hooks/use-language';

export default function LocalAi() {
    const { ai } = usePage().props;
    const { t } = useLanguage();
    const [working, setWorking] = useState(false);
    const title = useRef<HTMLHeadingElement>(null);
    const enable = useRef<HTMLButtonElement>(null);
    const live = useRef<HTMLElement>(null);
    const previous = useRef(ai.active);
    useEffect(() => {
        if (previous.current === ai.active) return;
        previous.current = ai.active;
        const frame = requestAnimationFrame(() => {
            (ai.active ? live : enable).current?.focus();
        });
        return () => cancelAnimationFrame(frame);
    }, [ai.active]);
    if (!ai.canActivate) return null;

    function change(adultDeveloper: boolean) {
        setWorking(true);
        router.post(
            '/local-ai',
            { adultDeveloper },
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => setWorking(false),
            },
        );
    }

    return (
        <aside
            aria-label={t('aiTitle')}
            className="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 border-b bg-muted px-4 py-1.5 text-sm"
        >
            {ai.active ? (
                <>
                    <strong ref={live} tabIndex={-1} data-testid="ai-live">
                        {t('aiLive')}
                    </strong>
                    {ai.translation && (
                        <Link
                            className="inline-flex min-h-11 items-center underline underline-offset-4"
                            href="/translation-demo"
                        >
                            {t('translationDemo')}
                        </Link>
                    )}
                    <Button
                        variant="outline"
                        aria-busy={working}
                        disabled={working}
                        data-testid="ai-disable"
                        onClick={() => change(false)}
                    >
                        {t('aiDisable')}
                    </Button>
                </>
            ) : (
                <Dialog>
                    <DialogTrigger asChild>
                        <Button
                            ref={enable}
                            variant="outline"
                            data-testid="ai-enable"
                        >
                            {t('aiEnable')}
                        </Button>
                    </DialogTrigger>
                    <DialogContent
                        className="max-h-[90dvh] overflow-y-auto"
                        onOpenAutoFocus={(event) => {
                            event.preventDefault();
                            title.current?.focus();
                        }}
                    >
                        <DialogTitle ref={title} tabIndex={-1}>
                            {t('aiEnable')}
                        </DialogTitle>
                        <DialogDescription className="rounded-lg bg-muted p-4 text-base leading-relaxed text-foreground">
                            {t('aiTerms')}
                        </DialogDescription>
                        <DialogClose asChild>
                            <Button variant="outline" disabled={working}>
                                {t('cancel')}
                            </Button>
                        </DialogClose>
                        <Button
                            aria-busy={working}
                            disabled={working}
                            data-testid="ai-consent"
                            onClick={() => change(true)}
                        >
                            {t('aiAdult')}
                        </Button>
                        {working && <p role="status">{t('loading')}</p>}
                    </DialogContent>
                </Dialog>
            )}
        </aside>
    );
}
