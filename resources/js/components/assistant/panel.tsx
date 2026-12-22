import { usePage } from '@inertiajs/react';
import {
    History,
    LoaderCircle,
    Minus,
    Plus,
    Send,
    Square,
    Trash2,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useLanguage } from '@/hooks/use-language';
import Bubble from './message';
import type { Resume } from './transport';
import { useConversation } from './use-conversation';

type Props = {
    resume?: Resume;
    minimize: (snapshot: Resume) => void;
    close: () => void;
};

export default function Panel({ resume, minimize, close }: Props) {
    const {
        props: { auth, ai },
        component,
    } = usePage();
    const { t } = useLanguage();
    const chat = useConversation(resume);
    const { threads, busy, messages, draft, conversation, notice, failure } =
        chat;
    const [deleting, setDeleting] = useState(false);
    const input = useRef<HTMLTextAreaElement>(null);
    const transcript = useRef<HTMLDivElement>(null);
    const following = useRef(true);
    const stop = useRef<HTMLButtonElement>(null);
    const blocked = !!busy;
    const sending = busy === 'send';
    const completed = notice === 'aiDone' && messages.at(-1);
    const questions = [
        component.startsWith('requests/') || component.startsWith('agreements/')
            ? 'rqWhen'
            : component.startsWith('profiles/')
              ? 'aiTutorQuestion'
              : auth.user
                ? 'aiSettingsQuestion'
                : 'aiStartQuestion',
        component.startsWith('auth/') || component === 'settings/security'
            ? 'aiPasswordQuestion'
            : 'aiHelpQuestion',
    ] as const;

    useEffect(() => {
        const region = transcript.current;
        if (!region) return;
        if (threads || (!messages.length && !chat.partial)) {
            region.scrollTop = 0;
            following.current = true;
        } else if (following.current) region.scrollTop = region.scrollHeight;
    }, [messages, threads, chat.partial]);
    useEffect(() => {
        if (threads) transcript.current?.focus();
        else if (document.activeElement === document.body)
            (sending ? stop : input).current?.focus();
    }, [threads, sending, blocked, deleting]);

    const button = 'size-[44px] shrink-0';
    return (
        <div className="flex min-h-0 min-w-0 flex-col gap-2">
            <div className="flex flex-wrap items-center gap-1 border-b pb-2">
                <Button
                    data-testid="assistant-new"
                    variant="outline"
                    size="icon"
                    className={button}
                    aria-label={t('aiNew')}
                    title={t('aiNew')}
                    disabled={blocked || deleting}
                    onClick={() => {
                        chat.reset();
                        requestAnimationFrame(() => input.current?.focus());
                    }}
                >
                    <Plus aria-hidden />
                </Button>
                <Button
                    data-testid="assistant-history"
                    variant={threads ? 'secondary' : 'ghost'}
                    size="icon"
                    className={button}
                    aria-label={t('aiHistory')}
                    title={t('aiHistory')}
                    aria-pressed={!!threads}
                    disabled={blocked || deleting}
                    onClick={threads ? chat.back : chat.showHistory}
                >
                    <History aria-hidden />
                </Button>
                {!threads && conversation && (
                    <Button
                        data-testid="assistant-delete"
                        variant="ghost"
                        size="icon"
                        className={button + ' text-destructive-foreground'}
                        aria-label={t('aiDelete')}
                        title={t('aiDelete')}
                        disabled={blocked || deleting}
                        onClick={() => setDeleting(true)}
                    >
                        <Trash2 aria-hidden />
                    </Button>
                )}
                <Button
                    data-testid="assistant-minimize"
                    variant="ghost"
                    size="icon"
                    className={button + ' ms-auto'}
                    aria-label={t('aiMinimize')}
                    title={t('aiMinimize')}
                    onClick={() => minimize({ conversation, draft })}
                >
                    <Minus aria-hidden />
                </Button>
            </div>

            {deleting ? (
                <div
                    role="group"
                    aria-labelledby="delete-hint"
                    className="grid gap-3"
                >
                    <p id="delete-hint">
                        {t(threads ? 'aiClearHint' : 'aiDeleteHint')}
                    </p>
                    <Button
                        autoFocus
                        variant="outline"
                        onClick={() => setDeleting(false)}
                    >
                        {t('cancel')}
                    </Button>
                    <Button
                        data-testid="assistant-erase"
                        variant="destructive"
                        onClick={() => {
                            setDeleting(false);
                            chat.erase();
                        }}
                    >
                        {t(threads ? 'aiClear' : 'aiDelete')}
                    </Button>
                </div>
            ) : (
                <>
                    <div
                        ref={transcript}
                        role="region"
                        aria-label={t(threads ? 'aiHistory' : 'aiReply')}
                        tabIndex={0}
                        className="min-h-[6rem] flex-1 space-y-4 overflow-y-auto overscroll-contain px-1 py-2"
                        onScroll={(event) => {
                            const el = event.currentTarget;
                            following.current =
                                el.scrollHeight -
                                    el.clientHeight -
                                    el.scrollTop <
                                24;
                        }}
                    >
                        {ai.fake && (
                            <p className="rounded-md bg-secondary px-3 py-2 text-sm font-semibold text-link">
                                {t('aiMock')}
                            </p>
                        )}
                        <p className="rounded-lg bg-muted p-3 text-sm leading-relaxed text-muted-foreground">
                            {t('aiPrivacy')}
                        </p>
                        {threads ? (
                            <div className="grid gap-2">
                                <h3 className="font-semibold">
                                    {t('aiHistory')}
                                </h3>
                                {!threads.length ? (
                                    <p>{t('aiEmpty')}</p>
                                ) : (
                                    <>
                                        {threads.map((thread) => (
                                            <Button
                                                data-testid="assistant-thread"
                                                key={thread.id}
                                                variant="outline"
                                                className="justify-start text-start"
                                                disabled={blocked}
                                                onClick={() =>
                                                    chat.select(thread.id)
                                                }
                                            >
                                                <bdi>{thread.title}</bdi>
                                            </Button>
                                        ))}
                                        <Button
                                            data-testid="assistant-clear"
                                            variant="ghost"
                                            className="text-destructive-foreground"
                                            disabled={blocked}
                                            onClick={() => setDeleting(true)}
                                        >
                                            <Trash2 aria-hidden />
                                            {t('aiClear')}
                                        </Button>
                                    </>
                                )}
                            </div>
                        ) : (
                            <>
                                {messages.length === 0 && !blocked && (
                                    <div className="grid gap-2">
                                        {questions.map((key) => (
                                            <Button
                                                key={key}
                                                variant="secondary"
                                                className="justify-start text-start"
                                                onClick={() => {
                                                    chat.edit(t(key));
                                                    input.current?.focus();
                                                }}
                                            >
                                                {t(key)}
                                            </Button>
                                        ))}
                                    </div>
                                )}
                                <ol className="space-y-5">
                                    {messages.map((row, index) => (
                                        <Bubble
                                            key={conversation + '-' + index}
                                            row={row}
                                            blocked={blocked}
                                            confirm={chat.confirm}
                                            dismiss={chat.dismiss}
                                            close={close}
                                        />
                                    ))}
                                </ol>
                                {chat.partial && (
                                    <p
                                        data-testid="assistant-stream"
                                        aria-hidden="true"
                                        className="whitespace-pre-wrap"
                                    >
                                        {chat.partial}
                                    </p>
                                )}
                            </>
                        )}
                    </div>
                    <p
                        role="status"
                        aria-atomic="true"
                        className={
                            blocked || notice
                                ? 'flex items-center gap-2 text-sm font-semibold text-link'
                                : 'sr-only'
                        }
                    >
                        {blocked && (
                            <LoaderCircle
                                aria-hidden
                                className="size-4 shrink-0 motion-safe:animate-spin"
                            />
                        )}
                        {blocked
                            ? t(sending ? 'aiThinking' : 'loading')
                            : notice
                              ? t(notice)
                              : ''}
                        {completed && (
                            <span className="sr-only" lang={completed.locale}>
                                {completed.text}
                            </span>
                        )}
                    </p>
                    {failure && (
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-destructive-foreground p-2">
                            <p
                                role="alert"
                                className="text-sm text-destructive-foreground"
                            >
                                {t(failure.key)}
                            </p>
                            {failure.retry && (
                                <Button
                                    data-testid="assistant-retry"
                                    variant="outline"
                                    onClick={failure.retry}
                                >
                                    {t('retry')}
                                </Button>
                            )}
                            {failure.key === 'aiInterrupted' && (
                                <Button
                                    variant="outline"
                                    onClick={chat.showHistory}
                                >
                                    {t('aiHistory')}
                                </Button>
                            )}
                        </div>
                    )}
                    {!threads && (
                        <div className="grid min-w-0 gap-2 rounded-xl border border-input bg-background p-2">
                            <label
                                htmlFor="assistant-input"
                                className="sr-only"
                            >
                                {t('aiMessage')}
                            </label>
                            <textarea
                                ref={input}
                                id="assistant-input"
                                autoComplete="off"
                                spellCheck={false}
                                rows={2}
                                maxLength={1200}
                                value={draft}
                                readOnly={blocked}
                                className="max-h-[25dvh] min-h-12 w-full resize-none rounded-md p-1 text-base"
                                placeholder={t(
                                    conversation ? 'aiFollowUp' : 'aiMessage',
                                )}
                                onChange={(event) =>
                                    chat.edit(event.target.value)
                                }
                                onKeyDown={(event) => {
                                    if (
                                        event.key === 'Enter' &&
                                        !event.shiftKey &&
                                        !event.nativeEvent.isComposing
                                    ) {
                                        event.preventDefault();
                                        if (!blocked && !event.repeat)
                                            chat.send();
                                    }
                                }}
                            />
                            {sending ? (
                                <Button
                                    ref={stop}
                                    data-testid="assistant-stop"
                                    variant="outline"
                                    onClick={chat.stop}
                                >
                                    <Square aria-hidden />
                                    {t('aiStop')}
                                </Button>
                            ) : (
                                <Button
                                    data-testid="assistant-send"
                                    disabled={blocked || !draft.trim()}
                                    onClick={chat.send}
                                >
                                    <Send aria-hidden />
                                    {t('aiSend')}
                                </Button>
                            )}
                        </div>
                    )}
                </>
            )}
        </div>
    );
}
