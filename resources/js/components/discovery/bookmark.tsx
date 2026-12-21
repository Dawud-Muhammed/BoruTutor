import { Link, usePage } from '@inertiajs/react';
import { Bookmark as Icon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { useLanguage } from '@/hooks/use-language';
import { requestHeaders } from '@/lib/http';
import { destroy, store } from '@/routes/bookmarks';
import { signIn } from '@/routes/discovery';
import {
    store as saveWork,
    destroy as removeWork,
    signIn as workLogin,
} from '@/routes/work';

type Props = { publicId: string; initial: boolean };
const messages = {
    work: {
        save: 'workSave',
        remove: 'workRemove',
        added: 'workAdded',
        removed: 'workRemoved',
        missing: 'workUnavailable',
        login: 'workSaveLogin',
    },
    tutor: {
        save: 'saveTutor',
        remove: 'removeTutor',
        added: 'tutorSaved',
        removed: 'tutorRemoved',
        missing: 'savedMissing',
        login: 'saveLogin',
    },
} as const;

const style =
    'inline-flex size-10 max-w-full shrink-0 items-center justify-center rounded-lg text-link hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring';

export default function Bookmark({
    publicId,
    initial,
    name,
    work = false,
}: Props & { name: string; work?: boolean }) {
    const { t } = useLanguage();
    const { workspace, auth } = usePage().props;
    const eventName = work ? 'work:saved' : 'discovery:saved';
    const labels = work ? messages.work : messages.tutor;
    const login = t(labels.login);
    const [saved, setSaved] = useState(initial);
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        setSaved(initial);
    }, [publicId, initial]);
    useEffect(() => {
        function sync(event: Event) {
            const change = (event as CustomEvent<Props>).detail;
            if (change.publicId === publicId) setSaved(change.initial);
        }
        window.addEventListener(eventName, sync);
        return () => window.removeEventListener(eventName, sync);
    }, [publicId, eventName]);
    if (!auth.user)
        return (
            <Link
                data-test={work ? 'save-work-login' : 'save-login'}
                href={(work ? workLogin : signIn).url(publicId)}
                className={style}
                aria-label={login + ' · ' + name}
                title={login}
            >
                <Icon aria-hidden className="size-5" />
            </Link>
        );
    if (workspace?.category !== 'member' || !workspace.ready) return null;
    async function change() {
        if (busy) return;
        setBusy(true);
        try {
            const [add, remove] = work
                ? ([saveWork, removeWork] as const)
                : ([store, destroy] as const);
            const operation = (saved ? remove : add)(publicId);
            const result = await fetch(operation.url, {
                method: operation.method,
                headers: {
                    ...requestHeaders(),
                    'X-Profile-Scope': String(auth.user?.id),
                },
                credentials: 'same-origin',
                redirect: 'error',
            });
            if (!result.ok) {
                toast.error(
                    t(
                        result.status === 404
                            ? labels.missing
                            : result.status === 419
                              ? 'expired'
                              : 'failed',
                    ),
                );
                return;
            }
            const next = (await result.json()).saved;
            if (typeof next !== 'boolean') throw new Error();
            window.dispatchEvent(
                new CustomEvent<Props>(eventName, {
                    detail: { publicId, initial: next },
                }),
            );
            toast.success(t(next ? labels.added : labels.removed));
        } catch {
            toast.error(t('offline'));
        } finally {
            setBusy(false);
        }
    }
    const label = t(saved ? labels.remove : labels.save);
    return (
        <button
            type="button"
            data-test={work ? 'save-work' : 'save-tutor'}
            className={style}
            title={label}
            aria-label={label + ' · ' + name}
            aria-pressed={saved}
            disabled={busy}
            aria-busy={busy}
            onClick={change}
        >
            <Icon
                aria-hidden
                className="size-5"
                fill={saved ? 'currentColor' : 'none'}
            />
        </button>
    );
}
