import { LoaderCircle, Paperclip, Send, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useCommunication } from '@/hooks/use-communication';
import { useLanguage } from '@/hooks/use-language';
import { send, upload } from '@/routes/messages';
import type { LabelKey } from '@/types/workspace';
import { request } from './transport';
import type { Attachment } from './types';

type Props = { publicId: string; revoke: () => void; sent: () => void };
type Draft = { body: string; attachments: Attachment[] };
const empty = (): Draft => ({
    body: '',
    attachments: [],
});

export function Composer({ publicId, revoke, sent }: Props) {
    const { scope } = useCommunication();
    const { t, format } = useLanguage();
    const [draft, set] = useState(empty);
    const [error, fail] = useState<LabelKey>();
    const [status, report] = useState<
        'msgSending' | 'msgUploading' | 'msgSent'
    >();
    const [batch, setBatch] = useState({ start: 0, total: 0 });
    const lock = useRef<AbortController | null>(null);
    const text = useRef<HTMLTextAreaElement>(null);
    const file = useRef<HTMLInputElement>(null);
    const { body, attachments } = draft;
    const operation = useRef<string | null>(null);
    const busy = status === 'msgSending' || status === 'msgUploading';
    useEffect(() => () => lock.current?.abort(), []);

    // Retain the operation across interrupted submissions until the content changes.
    function change(edit: Partial<Draft>) {
        operation.current = null;
        set((draft) => ({ ...draft, ...edit }));
        fail(undefined);
        report(undefined);
    }
    async function attach(files: File[]) {
        if (!files.length || lock.current) return;
        if (
            files.length + attachments.length > 3 ||
            files.some((f) => f.size > 2 * 1024 * 1024)
        ) {
            fail('msgFile');
            return;
        }
        const controller = new AbortController();
        lock.current = controller;
        fail(undefined);
        setBatch({ start: attachments.length, total: files.length });
        report('msgUploading');
        const items = [...attachments];
        for (const selected of files) {
            const form = new FormData();
            form.append('file', selected);
            const { data, error } = await request<Attachment>(
                upload(publicId),
                scope,
                controller.signal,
                form,
            );
            if (controller.signal.aborted) return;
            if (error === 'msgExpired') return revoke();
            if (!data) {
                fail(
                    error === 'offline' || error === 'failed'
                        ? 'msgFile'
                        : error,
                );
                break;
            }
            items.push(data);
            operation.current = null;
            set((draft) => ({
                ...draft,
                attachments: [...items],
            }));
        }
        lock.current = null;
        report(undefined);
    }
    async function submit() {
        if (lock.current) return;
        const blank = !body.trim() && !attachments.length;
        if (blank || Array.from(body).length > 4000) {
            fail(blank ? 'msgEmpty' : 'msgInvalid');
            text.current?.focus();
            return;
        }
        const controller = new AbortController();
        lock.current = controller;
        fail(undefined);
        report('msgSending');
        operation.current ??= crypto.randomUUID();
        const { data, error } = await request<{ id: string }>(
            send(publicId),
            scope,
            controller.signal,
            {
                body,
                operationId: operation.current,
                attachments: attachments.map((item) => item.id),
            },
        );
        if (controller.signal.aborted) return;
        lock.current = null;
        if (error === 'msgExpired') return revoke();
        report(data ? 'msgSent' : undefined);
        if (!data) return fail(error);
        operation.current = null;
        set(empty());
        sent();
    }
    const fileError = error === 'msgFile';
    return (
        <form
            className="space-y-2 border-t p-[min(3vw,1rem)] pb-[max(1rem,env(safe-area-inset-bottom))]"
            aria-busy={busy}
            onSubmit={(e) => {
                e.preventDefault();
                void submit();
            }}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <label htmlFor="thread-body" className="font-semibold">
                    {t('msgWrite')}
                </label>
                <span className="text-xs text-muted-foreground">
                    {format.number(Array.from(body).length)} /{' '}
                    {format.number(4000)}
                </span>
            </div>
            <textarea
                ref={text}
                rows={2}
                id="thread-body"
                data-test="thread-body"
                autoComplete="off"
                className="workspace-input resize-y py-2 leading-relaxed"
                aria-invalid={error === 'msgEmpty' || error === 'msgInvalid'}
                aria-describedby={
                    error && !fileError ? 'thread-error' : 'thread-guidance'
                }
                value={body}
                readOnly={busy}
                onChange={(e) => change({ body: e.target.value })}
            />
            <p id="thread-guidance" className="text-xs text-muted-foreground">
                {t('msgPrivacy')}
            </p>
            {!!attachments.length && (
                <ul className="flex flex-wrap gap-2">
                    {attachments.map((f, i) => (
                        <li
                            key={f.id}
                            className="flex flex-wrap items-center gap-1 rounded-md border bg-muted ps-2 text-sm"
                            data-test="thread-attachment"
                        >
                            <span>
                                {t('msgFileLabel')} {format.number(i + 1)} ·{' '}
                                {format.number(Math.ceil(f.size / 1024))} KiB
                            </span>
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                disabled={busy}
                                onClick={() => {
                                    file.current?.focus();
                                    change({
                                        attachments: attachments.filter(
                                            (a) => a.id !== f.id,
                                        ),
                                    });
                                }}
                                aria-label={
                                    t('msgRemove') + ' ' + format.number(i + 1)
                                }
                            >
                                <X aria-hidden />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            {error && (
                <p
                    id="thread-error"
                    data-test="thread-error"
                    role="alert"
                    className="text-sm font-medium text-destructive-foreground"
                >
                    <a
                        href={fileError ? '#thread-file' : '#thread-body'}
                        className="underline"
                    >
                        {t(error)}
                    </a>
                </p>
            )}
            <div className="flex flex-wrap items-center justify-between gap-2">
                <label className="relative inline-flex min-h-11 items-center gap-2 rounded-md border border-input px-3 text-sm font-semibold focus-within:ring-2 focus-within:ring-ring hover:bg-muted">
                    <Paperclip className="size-4 shrink-0" aria-hidden />
                    {t('msgAdd')}
                    <input
                        type="file"
                        multiple
                        ref={file}
                        id="thread-file"
                        data-test="thread-file"
                        className="absolute inset-0 size-full min-w-0 cursor-pointer opacity-0"
                        accept=".png,.jpg,.jpeg,.pdf"
                        disabled={busy || attachments.length >= 3}
                        aria-invalid={fileError}
                        aria-describedby={
                            fileError ? 'thread-error' : 'thread-help'
                        }
                        onChange={(e) => {
                            void attach(Array.from(e.target.files ?? []));
                            e.target.value = '';
                        }}
                    />
                </label>
                <Button
                    type="submit"
                    data-test="thread-send"
                    aria-disabled={busy}
                    aria-busy={busy}
                >
                    {busy ? (
                        <LoaderCircle aria-hidden className="animate-spin" />
                    ) : (
                        <Send aria-hidden />
                    )}
                    {t(
                        error === 'offline' || error === 'failed'
                            ? 'retry'
                            : 'msgSend',
                    )}
                </Button>
            </div>
            <div className="flex min-h-5 flex-wrap items-center gap-2">
                <span
                    role="status"
                    data-test={status === 'msgSent' ? 'thread-sent' : undefined}
                    className="text-sm font-medium"
                >
                    {status && t(status)}
                    {status === 'msgUploading' &&
                        ' ' +
                            format.number(
                                Math.min(
                                    batch.total,
                                    attachments.length - batch.start + 1,
                                ),
                            ) +
                            ' / ' +
                            format.number(batch.total)}
                </span>
                {status === 'msgUploading' && (
                    <progress
                        className="h-2 w-full max-w-40 accent-primary"
                        aria-label={t('msgUploading')}
                        max={batch.total}
                        value={
                            batch.total === 1
                                ? undefined
                                : attachments.length - batch.start
                        }
                    />
                )}
            </div>
            <p id="thread-help" className="text-xs text-muted-foreground">
                {t('msgFiles')}
            </p>
        </form>
    );
}
