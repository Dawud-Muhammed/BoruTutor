import { SlidersHorizontal, X } from 'lucide-react';
import { useState } from 'react';
import { Choice } from '@/components/discovery/filter-fields';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useLanguage } from '@/hooks/use-language';
import { useIsMobile } from '@/hooks/use-mobile';
import type { Group, WorkFilters, WorkProps } from '@/types/work';
import type { LabelKey } from '@/types/workspace';

export type FilterControls = Pick<WorkProps, 'choices'> & {
    draft: WorkFilters;
    edit: (patch: WorkFilters) => void;
    run: (filters?: WorkFilters) => void;
    busy: boolean;
};
type Option = readonly [string, LabelKey];
function groups(choices: WorkProps['choices']): [Group, LabelKey, Option[]][] {
    return [
        [
            'posted',
            'workPosted',
            [
                ['student', 'student'],
                ['guardian', 'guardian'],
            ],
        ],
        [
            'format',
            'workType',
            choices.format.map((code) => [
                code,
                code === 'formatOnline' ? 'siteOnline' : 'findInPerson',
            ]),
        ],
        [
            'unit',
            'workBasis',
            [
                ['hour', 'workHourly'],
                ['week', 'workWeekly'],
                ['month', 'workMonthly'],
                ['session', 'workFixed'],
            ],
        ],
        [
            'kind',
            'workLearners',
            [
                ['individual', 'workSingle'],
                ['family', 'workFamily'],
                ['group', 'workGroup'],
            ],
        ],
    ];
}
export function Sidebar({
    draft,
    edit,
    run,
    choices,
    busy,
    dirty,
}: FilterControls & { dirty: boolean }) {
    const { t, format } = useLanguage();
    const count = Object.entries(draft).reduce(
        (sum, [name, value]) =>
            sum +
            (name === 'page' || name === 'sort' || !value
                ? 0
                : Array.isArray(value)
                  ? value.length
                  : 1),
        0,
    );
    const [open, setOpen] = useState(false);
    const mobile = useIsMobile();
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
        <form
            className="find-options work-options"
            onSubmit={(event) => {
                event.preventDefault();
                setOpen(false);
                run();
            }}
        >
            <header className={mobile ? 'pr-12' : undefined}>
                {mobile ? <SheetTitle>{title}</SheetTitle> : <h2>{title}</h2>}
                <button
                    type="button"
                    className="action-link"
                    data-test="work-reset"
                    onClick={() => {
                        setOpen(false);
                        run({});
                    }}
                >
                    {t('findReset')}
                </button>
            </header>
            {groups(choices).map(([name, label, options]) => {
                const active = draft[name] ?? [];
                return (
                    <fieldset key={name}>
                        <legend>{t(label)}</legend>
                        {options.map(([value, key]) => (
                            <label className="find-check" key={value}>
                                <input
                                    type="checkbox"
                                    data-test={'work-' + name + '-' + value}
                                    checked={active.includes(value)}
                                    onChange={(e) =>
                                        edit({
                                            [name]: e.target.checked
                                                ? [...active, value]
                                                : active.filter(
                                                      (x) => x !== value,
                                                  ),
                                        })
                                    }
                                />
                                <span>{t(key)}</span>
                            </label>
                        ))}
                    </fieldset>
                );
            })}
            <Choice
                name="work-language"
                label="language"
                empty="workLanguages"
                options={choices.teaching_language.map((code) => [code, code])}
                value={draft.language}
                onChange={(language) =>
                    edit({ language: language || undefined })
                }
            />
            {(mobile || dirty) && (
                <button
                    type="submit"
                    className="find-primary mt-2"
                    data-test="work-apply"
                    disabled={busy}
                >
                    {t('findApply')}
                </button>
            )}
        </form>
    );
    if (!mobile)
        return <aside className="find-panel work-panel">{content}</aside>;
    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger asChild>
                <button
                    className="find-drawer"
                    data-test="work-filters"
                    type="button"
                >
                    {title}
                </button>
            </SheetTrigger>
            <SheetContent
                side="left"
                aria-describedby={undefined}
                className="find-panel work-panel w-full max-w-md overflow-y-auto"
            >
                {content}
            </SheetContent>
        </Sheet>
    );
}

export function Chips({
    filters,
    choices,
    run,
}: Pick<WorkProps, 'filters' | 'choices'> & Pick<FilterControls, 'run'>) {
    const { t } = useLanguage();
    const chips: { label: string; patch: WorkFilters }[] = [];
    for (const key of ['subject', 'q', 'grade', 'area', 'language'] as const) {
        const value = filters[key];
        if (value)
            chips.push({
                label: key === 'q' ? value : t(value as LabelKey),
                patch: { [key]: undefined },
            });
    }
    for (const [name, , options] of groups(choices)) {
        for (const [value, key] of options) {
            const active = filters[name];
            if (active?.includes(value))
                chips.push({
                    label: t(key),
                    patch: { [name]: active.filter((x) => x !== value) },
                });
        }
    }
    if (!chips.length) return null;
    return (
        <div className="find-chips">
            {chips.map(({ label, patch }, index) => (
                <button
                    data-test="work-chip"
                    type="button"
                    key={index}
                    onClick={() =>
                        run({ ...filters, ...patch, page: undefined })
                    }
                    aria-label={t('findClear') + ' · ' + label}
                >
                    <span dir="auto">{label}</span>
                    <X aria-hidden />
                </button>
            ))}
            <button
                type="button"
                className="action-link"
                onClick={() => run({})}
            >
                {t('findReset')}
            </button>
        </div>
    );
}
