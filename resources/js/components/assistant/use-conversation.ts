import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { useAppearance } from '@/hooks/use-appearance';
import { useLanguage } from '@/hooks/use-language';
import {
    cancelPreference,
    confirmPreference,
    history,
    loadMessages,
    problem,
    remove,
    sendMessage,
} from './transport';
import type { Message, Proposal, Resume, Thread } from './transport';

type Operation = 'load' | 'send' | 'confirm' | 'delete' | 'cancel';
type Notice = 'aiApplied' | 'aiDone' | 'aiStopped' | 'aiEmpty' | 'aiCancelled';
type Failure = { key: ReturnType<typeof problem>; retry?: () => void };

export function useConversation(resume?: Resume) {
    const {
        ai: { scope },
    } = usePage().props;
    const { locale } = useLanguage();
    const { saveConfirmed } = useAppearance();
    const [conversation, setConversation] = useState<string | null>(null);
    const [draft, setDraft] = useState(resume?.draft ?? '');
    const [threads, setThreads] = useState<Thread[] | null>(null);
    const [messages, setMessages] = useState<Message[]>([]);
    const [partial, setPartial] = useState('');
    const [notice, setNotice] = useState<Notice>();
    const [failure, setFailure] = useState<Failure>();
    const [busy, setBusy] = useState<Operation | null>(null);
    const active = useRef<AbortController | null>(null);

    function reset() {
        setMessages([]);
        setConversation(null);
        setDraft('');
        setThreads(null);
        setNotice(undefined);
        setFailure(undefined);
    }

    async function run(
        operation: Operation,
        work: (signal: AbortSignal) => Promise<void>,
        retry?: () => void,
    ) {
        if (active.current) return;
        const controller = new AbortController();
        active.current = controller;
        setBusy(operation);
        setFailure(undefined);
        setNotice(undefined);
        try {
            await work(controller.signal);
        } catch (error) {
            if (controller.signal.aborted) return;
            const key = problem(error, operation === 'send');
            if (key === 'expired') reset();
            if (
                key === 'aiUnsafe' ||
                key === 'aiPrivate' ||
                key === 'aiProfileRefusal' ||
                key === 'aiRestricted'
            )
                setDraft('');
            setFailure({
                key,
                retry:
                    key === 'offline' ||
                    key === 'aiProblem' ||
                    key === 'aiBusy' ||
                    key === 'aiUnavailable'
                        ? retry
                        : undefined,
            });
        } finally {
            if (active.current === controller) {
                active.current = null;
                setBusy(null);
                setPartial('');
            }
        }
    }

    function stop() {
        active.current?.abort();
        active.current = null;
        setBusy(null);
        setPartial('');
        setNotice('aiStopped');
    }
    function showHistory() {
        void run(
            'load',
            async (signal) => {
                const rows = await history(scope, signal);
                signal.throwIfAborted();
                setThreads(rows);
            },
            showHistory,
        );
    }
    function select(id: string, restore = false) {
        void run(
            'load',
            async (signal) => {
                const rows = await loadMessages(scope, signal, id);
                signal.throwIfAborted();
                setMessages(rows);
                setThreads(null);
                setConversation(id);
                if (!restore) setDraft('');
            },
            () => select(id, restore),
        );
    }
    useEffect(() => {
        if (resume?.conversation) select(resume.conversation, true);
        return () => {
            active.current?.abort();
            active.current = null;
        };
    }, [resume]);

    function send() {
        const text = draft.trim();
        if (!text) return;
        void run(
            'send',
            async (signal) => {
                const result = await sendMessage(
                    scope,
                    signal,
                    { conversation, draft: text },
                    locale,
                    (delta) => {
                        setPartial((value) => value + delta);
                    },
                );
                signal.throwIfAborted();
                setConversation(result.conversation);
                setMessages((previous) => [
                    ...previous,
                    { role: 'user', locale, text },
                    result.message,
                ]);
                setDraft('');
                setNotice('aiDone');
            },
            send,
        );
    }
    function erase() {
        const id = threads ? null : conversation;
        if (!threads && !id) return;
        void run('delete', async (signal) => {
            await remove(scope, signal, id);
            signal.throwIfAborted();
            reset();
            setNotice('aiEmpty');
        });
    }
    function clearProposal(proposal: Proposal) {
        setMessages((previous) =>
            previous.map((message) =>
                message.proposal?.id === proposal.id
                    ? { ...message, proposal: null }
                    : message,
            ),
        );
    }
    function dismiss(proposal: Proposal) {
        void run('cancel', async (signal) => {
            await cancelPreference(scope, signal, proposal);
            signal.throwIfAborted();
            clearProposal(proposal);
            setNotice('aiCancelled');
        });
    }
    function confirm(proposal: Proposal) {
        void run('confirm', async (signal) => {
            await saveConfirmed(async () => {
                signal.throwIfAborted();
                const saved = await confirmPreference(scope, signal, proposal);
                signal.throwIfAborted();
                return saved;
            });
            signal.throwIfAborted();
            clearProposal(proposal);
            setNotice('aiApplied');
        });
    }

    return {
        conversation,
        threads,
        messages,
        partial,
        busy,
        notice,
        failure,
        draft,
        edit: (value: string) => {
            setDraft(value);
            setFailure(undefined);
            setNotice(undefined);
        },
        reset,
        stop,
        showHistory,
        back: () => setThreads(null),
        select,
        send,
        erase,
        confirm,
        dismiss,
    };
}
