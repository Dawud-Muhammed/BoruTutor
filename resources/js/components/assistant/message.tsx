import { Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, Check, Copy } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { useLanguage } from '@/hooks/use-language';
import { useAppearance } from '@/hooks/use-appearance';
import type { Message, Proposal } from './transport';

const guestLinks = [
    '/',
    '/login',
    '/register',
    '/forgot-password',
    '/enrol-mobile',
];
const memberLinks = [
    '/',
    '/dashboard',
    '/settings/profile',
    '/settings/security',
    '/settings/appearance',
    '/settings/support',
    '/notifications',
];

function discoveryLink(url: string) {
    if (
        /^\/(?:tutors|find-work)\/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iu.test(
            url,
        )
    )
        return true;
    if (url.startsWith('/find-work?')) {
        return url
            .slice(11)
            .split('&')
            .every((field) =>
                /^(?:subject|grade|area|language|format%5B0%5D)=[a-zA-Z0-9]+$/u.test(
                    field,
                ),
            );
    }
    if (!url.startsWith('/tutors?')) return false;
    return url
        .slice(8)
        .split('&')
        .every((field) =>
            /^(?:date=\d{4}-\d{2}-\d{2}|(?:start|end)=\d{2}%3A\d{2}|(?:subject|grade|language|format|method|area|unit|volunteer|max)=[a-zA-Z0-9.]+)$/u.test(
                field,
            ),
        );
}

function formatted(text: string) {
    return text
        .split(/(\*\*[^*\n]+\*\*|\x60[^\x60\n]+\x60)/u)
        .map((part, index) => {
            if (index % 2 === 0) return part;
            return part.startsWith('**') ? (
                <strong key={index}>{part.slice(2, -2)}</strong>
            ) : (
                <code key={index}>{part.slice(1, -1)}</code>
            );
        });
}

type Props = {
    row: Message;
    blocked: boolean;
    confirm: (proposal: Proposal) => void;
    dismiss: (proposal: Proposal) => void;
    close: () => void;
};

export default function Bubble({
    row,
    blocked,
    confirm,
    dismiss,
    close,
}: Props) {
    const { t, format } = useLanguage();
    const { auth, workspace } = usePage().props;
    const { saving } = useAppearance();
    const [copied, copy] = useClipboard();
    const [failed, setFailed] = useState(false);
    const assistant = row.role === 'assistant';
    const paths = auth.user ? [...memberLinks] : [...guestLinks];
    paths.push(
        '/tutors',
        '/how-it-works',
        '/faq',
        '/about',
        '/contact',
        '/find-work',
        '/courses-books',
        '/volunteer',
    );
    if (workspace?.ready && workspace.category === 'owner') {
        paths.push(
            '/owner/roles',
            '/owner/staff',
            '/owner/permissions',
            '/owner/queues',
            '/owner/audit',
            '/owner/content',
            '/owner/commission',
            '/owner/conditions',
        );
    }
    if (workspace?.category === 'member')
        paths.push(
            '/profile',
            '/profile/tutor',
            '/saved-tutors',
            '/agreements',
            '/bookings',
            '/messages',
            '/requests',
            '/requests/create',
        );
    if (workspace?.canVerify) paths.push('/staff/verifications');
    if (workspace?.canReview) paths.push('/staff/reviews');
    const links = row.links?.filter(
        (link) =>
            paths.includes(link.url) ||
            (workspace?.category === 'member' &&
                row.provider === 'site' &&
                /^\/(?:agreements|bookings)\/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}(?:\/review)?$/u.test(
                    link.url,
                )) ||
            (row.provider === 'site' && discoveryLink(link.url)),
    );
    const proposal = auth.user && row.proposal;
    const source =
        row.provider === 'site'
            ? 'aiPublished'
            : row.provider === 'live'
              ? 'aiLive'
              : row.provider === 'simulated'
                ? 'aiSimulated'
                : 'aiUnknown';

    function setting(value: Proposal['appearance']) {
        switch (value) {
            case 'text125':
            case 'text150':
            case 'text175':
            case 'text200':
                return (
                    t('textSize') +
                    ' ' +
                    format.percent(Number(value.slice(4)) / 100)
                );
            default:
                return t(value);
        }
    }

    return (
        <li
            data-speaker={row.role}
            className={
                assistant
                    ? 'space-y-3 border-s-2 border-link ps-3'
                    : 'ms-4 space-y-2 rounded-xl rounded-br-sm bg-secondary p-3'
            }
        >
            <p className="flex flex-wrap items-baseline gap-x-2 text-sm font-bold text-link">
                {assistant ? t('aiTitle') : t('aiYou')}
                {assistant && (
                    <span className="font-medium text-muted-foreground">
                        {t(source)}
                    </span>
                )}
            </p>
            <div
                lang={row.locale}
                dir="auto"
                className="leading-relaxed whitespace-pre-wrap"
            >
                {assistant && row.provider !== 'site'
                    ? formatted(row.text)
                    : row.text}
            </div>
            {assistant && (
                <>
                    {!!links?.length && (
                        <ul className="space-y-1">
                            {links.map((link) => (
                                <li key={link.url}>
                                    <Link
                                        className="motion-select inline-flex min-h-11 items-center gap-1 rounded-lg bg-secondary px-3 py-2 font-semibold text-link underline-offset-4 hover:underline"
                                        href={link.url}
                                        lang={link.locale}
                                        onClick={close}
                                    >
                                        {link.label}
                                        <ArrowUpRight
                                            className="size-4 shrink-0"
                                            aria-hidden
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                    {proposal && (
                        <div
                            role="group"
                            aria-labelledby={'change-' + proposal.id}
                            className="grid gap-3 rounded-lg border border-input p-3"
                        >
                            <p id={'change-' + proposal.id}>
                                {proposal.appearance === 'resetPreferences'
                                    ? t('aiConfirmReset')
                                    : t('aiConfirmTheme', {
                                          theme: setting(proposal.appearance),
                                      })}
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    data-testid="assistant-cancel"
                                    variant="outline"
                                    disabled={blocked}
                                    onClick={() => dismiss(proposal)}
                                >
                                    {t('cancel')}
                                </Button>
                                <Button
                                    data-testid="assistant-confirm"
                                    aria-describedby={'change-' + proposal.id}
                                    disabled={blocked || saving}
                                    onClick={() => confirm(proposal)}
                                >
                                    {t('confirmAction')}
                                </Button>
                            </div>
                        </div>
                    )}
                    <Button
                        data-testid="assistant-copy"
                        variant="ghost"
                        className="text-muted-foreground"
                        onClick={async () => setFailed(!(await copy(row.text)))}
                    >
                        {copied ? <Check aria-hidden /> : <Copy aria-hidden />}
                        <span aria-live="polite">
                            {copied ? t('aiCopied') : t('aiCopy')}
                        </span>
                    </Button>
                    {failed && <p role="alert">{t('aiCopyFailed')}</p>}
                </>
            )}
        </li>
    );
}
