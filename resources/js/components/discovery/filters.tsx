import { SlidersHorizontal } from 'lucide-react';
import { lazy, Suspense, useState } from 'react';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useLanguage } from '@/hooks/use-language';
import { useIsMobile } from '@/hooks/use-mobile';
import type {
    DiscoveryProps,
    SearchFilters,
    TutorSummary,
} from '@/types/discovery';
import { FilterFields } from './filter-fields';
import { updateFilters } from './use-search';
import type { Edit } from './use-search';

function MapError() {
    const { t } = useLanguage();
    return <p role="status">{t('findMapError')}</p>;
}
const DiscoveryMap = lazy(() =>
    import('./map').catch(() => ({ default: MapError })),
);

type Props = Pick<DiscoveryProps, 'choices'> & {
    draft: SearchFilters;
    applied: SearchFilters;
    edit: Edit;
    search: (next?: SearchFilters) => void;
    tutors: TutorSummary[];
    busy: boolean;
    count: number;
    focusField?: string;
};

export function Filters({
    draft,
    applied,
    edit,
    search,
    tutors,
    choices,
    busy,
    count,
    focusField,
}: Props) {
    const mobile = useIsMobile();
    const { t, format } = useLanguage();
    const [open, setOpen] = useState(false);
    function apply(next?: SearchFilters) {
        setOpen(false);
        search(next);
    }
    function focusInvalid() {
        if (!focusField) return;
        const input = document.getElementById('find-' + focusField);
        input?.closest('details')?.setAttribute('open', '');
        input?.focus();
    }
    const title = (
        <>
            <SlidersHorizontal aria-hidden />
            {t('findFilters')}
            {count > 0 && (
                <span className="find-count">{format.number(count)}</span>
            )}
        </>
    );
    const content = (
        <div className="find-options">
            <header className={mobile ? 'pr-12' : undefined}>
                {mobile ? (
                    <SheetTitle className="flex flex-wrap items-center gap-2">
                        {title}
                    </SheetTitle>
                ) : (
                    <h2>{title}</h2>
                )}
                <button
                    type="button"
                    className="action-link"
                    data-test="find-reset"
                    onClick={() => apply({})}
                >
                    {t('findReset')}
                </button>
            </header>
            <Suspense
                fallback={
                    <p
                        role="status"
                        className="grid aspect-[1.68] w-full place-items-center rounded-xl border bg-muted"
                    >
                        {t('loading')}
                    </p>
                }
            >
                <DiscoveryMap
                    area={applied.area}
                    radius={applied.radius ?? 5}
                    tutors={tutors}
                    onArea={(area) => apply(updateFilters(draft, { area }))}
                />
            </Suspense>
            <form
                className="find-options"
                noValidate
                onSubmit={(e) => {
                    e.preventDefault();
                    apply();
                }}
            >
                <FilterFields
                    choices={choices}
                    draft={draft}
                    edit={edit}
                    showMore={
                        !!(
                            draft.method ||
                            draft.day ||
                            draft.date ||
                            draft.start ||
                            draft.end ||
                            draft.support?.length
                        )
                    }
                />
                <button
                    type="submit"
                    className="find-primary"
                    data-test="find-apply"
                    disabled={busy}
                >
                    {t('findApply')}
                </button>
            </form>
        </div>
    );
    return mobile ? (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger asChild>
                <button
                    type="button"
                    data-test="find-filters"
                    className="find-drawer"
                >
                    {title}
                </button>
            </SheetTrigger>
            <SheetContent
                aria-describedby={undefined}
                className="find-panel w-full max-w-md overflow-y-auto p-4"
                side="left"
                onOpenAutoFocus={(e) => {
                    if (focusField) {
                        e.preventDefault();
                        focusInvalid();
                    }
                }}
            >
                {content}
            </SheetContent>
        </Sheet>
    ) : (
        <aside className="find-panel">{content}</aside>
    );
}
