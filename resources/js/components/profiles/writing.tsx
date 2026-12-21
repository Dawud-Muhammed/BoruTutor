import { usePage } from '@inertiajs/react';
import { PenLine } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { problem } from '@/components/assistant/transport';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useLanguage } from '@/hooks/use-language';
import { requestHeaders } from '@/lib/http';

type Props = {
    field: 'bio' | 'headline' | 'request' | 'proposal';
    value: string;
    maxLength?: number;
    onApply: (text: string) => void;
};

export default function Writing(props: Props) {
    const { ai, workspace } = usePage().props;
    const { locale } = useLanguage();
    if (!ai.assistant || !ai.scope || workspace?.category !== 'member')
        return null;
    return (
        <Copyeditor key={[ai.scope, ai.mode, locale].join(':')} {...props} />
    );
}

function Copyeditor({
    field,
    value,
    maxLength = field === 'bio' ? 1800 : 140,
    onApply,
}: Props) {
    const { ai } = usePage().props;
    const { t, locale, format } = useLanguage();
    const [open, setOpen] = useState(false);
    const [before, setBefore] = useState('');
    const [selection, setSelection] = useState('');
    const [proposal, setProposal] = useState<string>();
    const [error, setError] = useState<ReturnType<typeof problem>>();
    const [busy, setBusy] = useState(false);
    const active = useRef<AbortController | null>(null);
    const editor = useRef<HTMLTextAreaElement>(null);
    const label = t(
        (
            {
                bio: 'aiPolishBio',
                headline: 'aiPolishHeadline',
                request: 'jobsRequest',
                proposal: 'jobsOffer',
            } as const
        )[field],
    );
    const limit = Math.min(1200, maxLength);
    const reviewed = proposal !== undefined;

    useEffect(() => () => active.current?.abort(), []);

    function toggle(next: boolean) {
        active.current?.abort();
        active.current = null;
        setOpen(next);
        setError(undefined);
        setBusy(false);
        setProposal(undefined);
        setBefore(next ? value : '');
        setSelection(next ? value : '');
    }

    async function request() {
        if (active.current) return;
        const controller = new AbortController();
        active.current = controller;
        setBusy(true);
        setError(undefined);
        try {
            const response = await fetch('/profile/writing', {
                method: 'POST',
                redirect: 'error',
                cache: 'no-store',
                headers: { ...requestHeaders(), 'X-AI-Scope': ai.scope },
                body: JSON.stringify({
                    locale,
                    field,
                    selection,
                    requestId: crypto.randomUUID(),
                    consent: true,
                }),
                signal: controller.signal,
            });
            const data = await response.json();
            if (controller.signal.aborted) return;
            if (!response.ok || typeof data.text !== 'string')
                throw new Error(data.reason);
            setProposal(data.text);
            requestAnimationFrame(() => editor.current?.focus());
        } catch (cause) {
            if (!controller.signal.aborted) setError(problem(cause, false));
        } finally {
            if (controller === active.current) {
                active.current = null;
                setBusy(false);
            }
        }
    }

    return (
        <Dialog open={open} onOpenChange={toggle}>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="link"
                    className="h-auto max-w-full justify-self-start px-0 text-start whitespace-normal"
                    data-test={'writing-' + field}
                >
                    <PenLine aria-hidden />
                    {label}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-auto">
                <DialogTitle className="pe-10 leading-snug">
                    {label}
                </DialogTitle>
                <DialogDescription>{t('aiReviewSelection')}</DialogDescription>
                <p className="text-sm">{t(ai.fake ? 'aiMock' : 'aiPrivacy')}</p>
                <label className="grid min-w-0 gap-2">
                    <span className="font-semibold">
                        {t('aiSelection')} · {format.number(selection.length)} /{' '}
                        {format.number(limit)}
                    </span>
                    <textarea
                        className="workspace-input"
                        rows={3}
                        value={selection}
                        readOnly={busy}
                        maxLength={maxLength}
                        onChange={(e) => {
                            setSelection(e.target.value);
                            setProposal(undefined);
                            setError(undefined);
                        }}
                    />
                </label>
                {reviewed && (
                    <label className="grid min-w-0 gap-2">
                        <span className="font-semibold">
                            {t('aiProposedText')} ·{' '}
                            {format.number(proposal.length)} /{' '}
                            {format.number(maxLength)}
                        </span>
                        <textarea
                            ref={editor}
                            className="workspace-input"
                            rows={4}
                            value={proposal}
                            maxLength={maxLength}
                            onChange={(e) => setProposal(e.target.value)}
                        />
                    </label>
                )}
                {busy && <p role="status">{t('aiThinking')}</p>}
                {error && <p role="alert">{t(error)}</p>}
                {before !== value && (
                    <p role="alert">{t('contentUnavailable')}</p>
                )}
                <DialogFooter>
                    <DialogClose asChild>
                        <Button type="button" variant="outline">
                            {t('cancel')}
                        </Button>
                    </DialogClose>
                    {reviewed ? (
                        <Button
                            type="button"
                            data-test={'writing-apply-' + field}
                            disabled={
                                before !== value ||
                                !proposal.trim() ||
                                proposal.length > maxLength
                            }
                            onClick={() => {
                                onApply(proposal);
                                toggle(false);
                            }}
                        >
                            {t('aiApplyEdit')}
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            data-test={'writing-request-' + field}
                            onClick={request}
                            disabled={
                                !selection.trim() ||
                                selection.length > limit ||
                                busy ||
                                before !== value
                            }
                        >
                            {t(error ? 'retry' : 'aiRequestEdit')}
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
