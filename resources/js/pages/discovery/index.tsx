import { Head } from '@inertiajs/react';
import { SearchX } from 'lucide-react';
import { ActiveFilters, useChips } from '@/components/discovery/active-filters';
import { CompareBar, useComparison } from '@/components/discovery/compare';
import { Choice } from '@/components/discovery/filter-fields';
import { Filters } from '@/components/discovery/filters';
import { Pagination } from '@/components/discovery/pagination';
import { SearchBar } from '@/components/discovery/search-bar';
import TutorCard from '@/components/discovery/tutor-card';
import { hasOrigin, useSearch } from '@/components/discovery/use-search';
import { useResultFocus } from '@/hooks/use-result-focus';
import { useLanguage } from '@/hooks/use-language';
import type { DiscoveryProps } from '@/types/discovery';
import type { LabelKey } from '@/types/workspace';

function focusInput(field: string) {
    const input = document.getElementById('find-' + field);
    if (input) {
        input.closest('details')?.setAttribute('open', '');
        input.focus();
    } else {
        document
            .querySelector<HTMLButtonElement>('[data-test="find-filters"]')
            ?.click();
    }
}

export default function Discovery(props: DiscoveryProps) {
    const { t, format } = useLanguage();
    useResultFocus();
    const { draft, applied, results, edit, run, busy, cancel, fault } =
        useSearch(props);
    const choices = props.choices;
    const comparison = useComparison();
    const chips = useChips(applied);
    const sorts: [string, LabelKey][] = [['relevant', 'findRelevant']];
    if (hasOrigin(draft)) sorts.push(['nearest', 'findNearest']);
    if (draft.unit) sorts.push(['low', 'findLow'], ['high', 'findHigh']);
    const field =
        fault?.key === 'dsUnit'
            ? 'unit'
            : fault?.key === 'dsLocation'
              ? 'area'
              : fault?.field;
    return (
        <div className="site-width find-page">
            <Head title={t('findTitle')} />
            <h1>{t('findTitle')}</h1>
            <SearchBar
                {...{ draft, edit, choices, busy }}
                places={props.places}
                submit={() => void run()}
            />
            {fault && (
                <div
                    className="find-error"
                    data-test="find-error"
                    id="find-error"
                    role="alert"
                    tabIndex={-1}
                >
                    {field ? (
                        <a
                            href={'#find-' + field}
                            onClick={(e) => {
                                e.preventDefault();
                                focusInput(field);
                            }}
                        >
                            {t(fault.key)}
                        </a>
                    ) : (
                        <>
                            {t(fault.key)}
                            <button
                                type="button"
                                className="action-link"
                                onClick={() =>
                                    fault.key === 'expired'
                                        ? window.location.reload()
                                        : void run()
                                }
                            >
                                {t('retry')}
                            </button>
                        </>
                    )}
                </div>
            )}
            <div className="find-layout">
                <Filters
                    {...{ draft, applied, edit, choices, busy }}
                    focusField={field}
                    tutors={results.tutors}
                    count={chips.length}
                    search={run}
                />
                <section className="min-w-0" aria-labelledby="find-results">
                    <div className="find-toolbar">
                        <h2
                            id="find-results"
                            data-test="find-results"
                            tabIndex={-1}
                            aria-live="polite"
                            aria-atomic="true"
                        >
                            {busy ? (
                                t('loading')
                            ) : (
                                <>
                                    {t('findResults')}{' '}
                                    <span className="find-count">
                                        {format.number(results.total)}
                                    </span>
                                </>
                            )}
                        </h2>
                        {busy && (
                            <button
                                type="button"
                                className="action-link"
                                onClick={cancel}
                            >
                                {t('cancel')}
                            </button>
                        )}
                        <Choice
                            label="findSort"
                            name="sort"
                            value={draft.sort || 'relevant'}
                            options={sorts}
                            onChange={(sort) =>
                                void run({ ...draft, sort, page: 1 })
                            }
                        />
                    </div>
                    <ActiveFilters
                        chips={chips}
                        applied={applied}
                        search={run}
                    />
                    {hasOrigin(applied) && (
                        <p className="mb-3 text-sm text-muted-foreground">
                            {t('findDistance')}
                        </p>
                    )}
                    <CompareBar filters={applied} {...comparison} />
                    {results.tutors.length > 0 ? (
                        <div className="find-grid" aria-busy={busy}>
                            {results.tutors.map((tutor) => (
                                <TutorCard
                                    key={tutor.publicId}
                                    tutor={tutor}
                                    ids={comparison.ids}
                                    toggle={comparison.toggle}
                                />
                            ))}
                        </div>
                    ) : (
                        !busy &&
                        !fault && (
                            <div className="find-empty" data-test="find-empty">
                                <SearchX aria-hidden />
                                <h3>
                                    {t(
                                        applied.volunteer
                                            ? 'findNoVolunteer'
                                            : hasOrigin(applied)
                                              ? 'findLocalEmpty'
                                              : 'findNoMatches',
                                    )}
                                </h3>
                                <p>{t('findAdjust')}</p>
                                <button
                                    type="button"
                                    className="find-primary"
                                    onClick={() => void run({})}
                                >
                                    {t('siteViewAll')}
                                </button>
                            </div>
                        )
                    )}
                    <Pagination
                        page={results.page}
                        last={results.last}
                        go={(page) => void run({ ...applied, page })}
                    />
                </section>
            </div>
        </div>
    );
}
