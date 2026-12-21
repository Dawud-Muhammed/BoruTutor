import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Scale } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useLanguage } from '@/hooks/use-language';
import { requestHeaders } from '@/lib/http';
import { compare } from '@/routes/discovery';
import type { SearchFilters, TutorSummary } from '@/types/discovery';
import type { LabelKey } from '@/types/workspace';
import CompareCard from './compare-card';

export function useComparison() {
    const [ids, setIds] = useState<string[]>([]);
    function toggle(id: string) {
        setIds((current) =>
            current.includes(id)
                ? current.filter((x) => x !== id)
                : current.length < 3
                  ? [...current, id]
                  : current,
        );
    }
    return { ids, toggle, clear: () => setIds([]) };
}
type Selection = ReturnType<typeof useComparison>;
export function ComparePick({
    id,
    ids,
    name,
    toggle,
}: Omit<Selection, 'clear'> & { name: string; id: string }) {
    const { t } = useLanguage();
    const checked = ids.includes(id);
    const full = !checked && ids.length === 3;
    return (
        <label className="flex min-h-10 w-fit items-center gap-2 text-sm wrap-anywhere">
            <input
                type="checkbox"
                data-test="compare-pick"
                className="size-4 shrink-0 accent-primary"
                checked={checked}
                disabled={full}
                onChange={() => toggle(id)}
            />
            {t(full ? 'compareLimit' : 'comparePick')}
            <span className="sr-only">{name}</span>
        </label>
    );
}

export function CompareBar({
    ids,
    toggle,
    clear,
    filters,
}: Selection & { filters?: SearchFilters }) {
    const { t, format } = useLanguage();
    const scope = String(usePage().props.auth.user?.id ?? 'guest');
    const [open, show] = useState(false);
    const [rows, display] = useState<TutorSummary[]>([]);
    const [error, report] = useState<LabelKey | null>(null);
    const [attempt, retry] = useState(0);
    const area = filters?.area;
    const lat = filters?.lat;
    const lng = filters?.lng;
    const radius = filters?.radius ?? 5;
    useEffect(() => {
        if (!open || !ids.length) return;
        const controller = new AbortController();
        report(null);
        display([]);
        fetch(compare.url(), {
            method: compare().method,
            headers: { ...requestHeaders(), 'X-Profile-Scope': scope },
            redirect: 'error',
            cache: 'no-store',
            body: JSON.stringify({
                ids,
                ...(area
                    ? { area, radius }
                    : lat != null
                      ? { lat, lng, radius }
                      : {}),
            }),
            signal: controller.signal,
        })
            .then(async (response) => {
                if (controller.signal.aborted) return;
                if (!response.ok) {
                    report(
                        response.status === 404
                            ? 'savedMissing'
                            : response.status === 419
                              ? 'expired'
                              : 'failed',
                    );
                    return;
                }
                const data = await response.json();
                if (!controller.signal.aborted) display(data.tutors);
            })
            .catch(() => {
                if (!controller.signal.aborted) report('offline');
            });
        return () => controller.abort();
    }, [open, ids, area, radius, lat, lng, attempt, scope]);
    if (!ids.length) return null;
    function reset() {
        requestAnimationFrame(() =>
            document
                .querySelector<HTMLElement>(
                    '#find-results, [data-test="compare-pick"]',
                )
                ?.focus(),
        );
        show(false);
        clear();
    }
    return (
        <>
            <aside
                data-test="compare-bar"
                className="sticky bottom-2 z-20 my-3 flex w-fit max-w-full flex-wrap items-center justify-center gap-2 rounded-xl border bg-card p-2 shadow-md"
            >
                <Button
                    type="button"
                    data-test="compare-open"
                    className="h-auto min-h-11 min-w-0 whitespace-normal"
                    onClick={() => {
                        display([]);
                        report(null);
                        show(true);
                    }}
                >
                    <Scale aria-hidden />
                    {t('compareTutors')}{' '}
                    <span aria-live="polite">
                        {format.number(ids.length)}/3
                    </span>
                </Button>
                <Button
                    variant="ghost"
                    className="h-auto min-h-11 whitespace-normal"
                    onClick={reset}
                    data-test="compare-clear"
                >
                    {t('findClear')}
                </Button>
            </aside>
            <Dialog open={open} onOpenChange={show}>
                <DialogContent
                    onCloseAutoFocus={(event) => {
                        const trigger =
                            document.querySelector<HTMLButtonElement>(
                                '[data-test="compare-open"]',
                            );
                        if (trigger) {
                            event.preventDefault();
                            trigger.focus();
                        }
                    }}
                    className="max-h-[90dvh] overflow-y-auto wrap-anywhere sm:max-w-5xl"
                >
                    <DialogTitle className="pr-6">
                        {t('compareTutors')}
                    </DialogTitle>
                    <DialogDescription>{t('compareNote')}</DialogDescription>
                    {error ? (
                        <div className="space-y-2">
                            <p role="alert">{t(error)}</p>
                            <Button
                                variant="outline"
                                onClick={() => retry((i) => i + 1)}
                            >
                                {t('retry')}
                            </Button>
                        </div>
                    ) : !rows.length ? (
                        <p role="status">{t('loading')}</p>
                    ) : (
                        <div className="grid min-w-0 gap-3 md:grid-cols-2 lg:grid-cols-3">
                            {rows
                                .filter((row) => ids.includes(row.publicId))
                                .map((row) => (
                                    <CompareCard
                                        key={row.publicId}
                                        tutor={row}
                                        remove={() =>
                                            ids.length === 1
                                                ? reset()
                                                : toggle(row.publicId)
                                        }
                                    />
                                ))}
                        </div>
                    )}
                    <Button
                        variant="outline"
                        className="h-auto min-h-11 whitespace-normal"
                        onClick={reset}
                    >
                        {t('findClear')}
                    </Button>
                </DialogContent>
            </Dialog>
        </>
    );
}
