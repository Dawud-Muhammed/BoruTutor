import { Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Check, Save } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import { index } from '@/routes/requests';
import { labels, relatedStep, stages } from './terms';
import type { Issues } from './terms';

export function RequestErrors({
    issues,
    go,
}: {
    issues: Issues;
    go: (step: number) => void;
}) {
    const { t } = useLanguage();
    const errors = Object.entries(issues);
    if (!errors.length) return null;
    function reveal(name: string, id: string) {
        const step = relatedStep(name);
        if (step !== null) go(step);
        // The field can be on another step and mounts after the state update.
        requestAnimationFrame(() => {
            const field =
                document.getElementById(id) ??
                document.getElementById('rq-panel');
            const disclosure = field?.closest('details');
            if (disclosure) disclosure.open = true;
            field?.focus();
        });
    }
    return (
        <div
            role="alert"
            data-test="rq-errors"
            tabIndex={-1}
            id="rq-errors"
            className="space-y-2 rounded-lg border border-destructive bg-card p-4 text-sm font-semibold"
        >
            {errors.map(([name, issue]) => {
                const id =
                    name === 'start_date' ? 'pr-start_date-year' : 'pr-' + name;
                return (
                    <p key={name}>
                        {name !== 'form' && (
                            <a
                                className="action-link me-2"
                                href={'#' + id}
                                onClick={(event) => {
                                    event.preventDefault();
                                    reveal(name, id);
                                }}
                            >
                                {t(labels[name as keyof typeof labels])}
                            </a>
                        )}
                        {t(issue)}
                    </p>
                );
            })}
            {errors.some(
                ([, message]) =>
                    message === 'rqRosterChanged' || message === 'expired',
            ) && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => window.location.reload()}
                >
                    {t('prReload')}
                </Button>
            )}
        </div>
    );
}

type Actions = {
    step: number;
    open: boolean;
    direct: boolean;
    confirmed: boolean;
    confirm: (value: boolean) => void;
    back: () => void;
    cancel: () => void;
    advance: (save?: boolean) => void;
};

export function EditorActions({
    step,
    open,
    direct,
    confirmed,
    confirm,
    back,
    cancel,
    advance,
}: Actions) {
    const { t } = useLanguage();
    const review = step === stages.length - 1;
    const submitLabel = open ? 'rqUpdate' : direct ? 'rqSend' : 'rqPublish';
    return (
        <>
            {review && (
                <>
                    {open && <p className="font-semibold">{t('rqRecheck')}</p>}
                    <label className="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-semibold">
                        <input
                            data-test="rq-confirm"
                            type="checkbox"
                            checked={confirmed}
                            onChange={(e) => confirm(e.target.checked)}
                            className="size-5 shrink-0 accent-primary"
                        />
                        {t('rqConfirm')}
                    </label>
                </>
            )}
            <div className="flex flex-wrap items-center gap-3 border-t pt-5">
                {step > 0 && (
                    <Button type="button" variant="outline" onClick={back}>
                        <ArrowLeft aria-hidden />
                        {t('rqBack')}
                    </Button>
                )}
                {open ? (
                    <Button type="button" variant="ghost" onClick={cancel}>
                        {t('cancel')}
                    </Button>
                ) : (
                    <>
                        <Button asChild variant="ghost">
                            <Link href={index.url()}>{t('cancel')}</Link>
                        </Button>
                        <Button
                            variant="secondary"
                            type="button"
                            data-test="rq-save"
                            onClick={() => advance(true)}
                        >
                            <Save aria-hidden />
                            {t('rqSave')}
                        </Button>
                    </>
                )}
                {review ? (
                    <Button
                        type="button"
                        className="ms-auto"
                        data-test="rq-publish"
                        disabled={!confirmed}
                        onClick={() => advance()}
                    >
                        <Check aria-hidden />
                        {t(submitLabel)}
                    </Button>
                ) : (
                    <Button
                        type="button"
                        className="ms-auto"
                        data-test="rq-next"
                        onClick={() => advance()}
                    >
                        {t('rqNext')}
                        <ArrowRight aria-hidden />
                    </Button>
                )}
            </div>
        </>
    );
}
