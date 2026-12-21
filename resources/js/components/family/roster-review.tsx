import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { Roster } from './types';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogFooter,
} from '@/components/ui/dialog';
import { useLanguage } from '@/hooks/use-language';
import { save } from '@/routes/family';

export default function RosterReview({
    data,
    people,
    open,
    setOpen,
}: {
    data: Roster;
    people: { value: number; label: string }[];
    open: boolean;
    setOpen: (open: boolean) => void;
}) {
    const { t } = useLanguage();
    const [busy, setBusy] = useState(false);
    const name = (value: number | null) =>
        people.find((person) => person.value === value)?.label;
    function submit() {
        if (busy) return;
        setBusy(true);
        router.post(save.url(), data, {
            preserveState: 'errors',
            onFinish: () => {
                setBusy(false);
                setOpen(false);
            },
        });
    }
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!busy) setOpen(next);
            }}
        >
            <DialogContent
                className="max-h-[85dvh] min-w-0 overflow-auto [overflow-wrap:anywhere]"
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    document.getElementById('family-review')?.focus();
                }}
            >
                <DialogTitle className="pr-8">{t('familyReview')}</DialogTitle>
                <DialogDescription>{t('familyRoles')}</DialogDescription>
                <p>
                    {data.format && t(data.format)} ·{' '}
                    {data.language && t(data.language)}
                </p>
                <ul className="divide-y">
                    {data.learners.map((person) => (
                        <li key={person.link} className="space-y-1 py-3">
                            <strong>{name(person.link)}</strong>
                            <p>
                                {person.grade && t(person.grade)} ·{' '}
                                {person.subjects
                                    .map((code) => t(code))
                                    .join(', ')}
                            </p>
                        </li>
                    ))}
                </ul>
                <dl className="grid gap-2 rounded-md bg-secondary p-4 text-secondary-foreground">
                    <dt className="font-semibold">{t('familyPayer')}</dt>
                    <dd>{name(data.payer)}</dd>
                    <dt className="font-semibold">{t('familyCustomer')}</dt>
                    <dd>{name(data.customer)}</dd>
                </dl>
                <DialogFooter className="flex-wrap">
                    <DialogClose asChild>
                        <Button variant="outline" disabled={busy}>
                            {t('cancel')}
                        </Button>
                    </DialogClose>
                    <Button
                        data-test="family-save"
                        onClick={submit}
                        disabled={busy}
                        aria-busy={busy}
                    >
                        {t('familySave')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
