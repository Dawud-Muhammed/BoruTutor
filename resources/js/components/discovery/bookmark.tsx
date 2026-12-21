import { Link, usePage } from '@inertiajs/react';
import { Bookmark as Icon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { useLanguage } from '@/hooks/use-language';
import { requestHeaders } from '@/lib/http';
import { destroy, store } from '@/routes/bookmarks';
import { signIn } from '@/routes/discovery';

type Props = { publicId: string; initial: boolean };
const style =
    'inline-flex size-10 max-w-full shrink-0 items-center justify-center rounded-lg text-link hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring';

export default function Bookmark({
    publicId,
    initial,
    name,
}: Props & { name: string }) {
    const { t } = useLanguage();
    const { workspace, auth } = usePage().props;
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
        window.addEventListener('discovery:saved', sync);
        return () => window.removeEventListener('discovery:saved', sync);
    }, [publicId]);
    if (!auth.user)
        return (
            <Link
                data-test="save-login"
                href={signIn.url(publicId)}
                className={style}
                aria-label={t('saveLogin') + ' · ' + name}
                title={t('saveLogin')}
            >
                <Icon aria-hidden className="size-5" />
            </Link>
        );
    if (workspace?.category !== 'member' || !workspace.ready) return null;
    async function change() {
        if (busy) return;
        setBusy(true);
        try {
            const operation = (saved ? destroy : store)(publicId);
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
                            ? 'savedMissing'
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
                new CustomEvent<Props>('discovery:saved', {
                    detail: { publicId, initial: next },
                }),
            );
            toast.success(t(next ? 'tutorSaved' : 'tutorRemoved'));
        } catch {
            toast.error(t('offline'));
        } finally {
            setBusy(false);
        }
    }
    const label = t(saved ? 'removeTutor' : 'saveTutor');
    return (
        <button
            type="button"
            data-test="save-tutor"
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
