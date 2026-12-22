import { Head, router } from '@inertiajs/react';
import { SearchX } from 'lucide-react';
import { useState } from 'react';
import { Choice } from '@/components/discovery/filter-fields';
import { Pagination } from '@/components/discovery/pagination';
import { unsafeKeyword } from '@/components/discovery/use-search';
import Card from '@/components/work/card';
import { Chips, Sidebar } from '@/components/work/filters';
import { Bar } from '@/components/work/search-bar';
import { useResultFocus } from '@/hooks/use-result-focus';
import { useLanguage } from '@/hooks/use-language';
import { work } from '@/routes/site';
import type { WorkProps, WorkFilters } from '@/types/work';
import type { LabelKey } from '@/types/workspace';

export default function Directory({
    site,
    results,
    choices,
    places,
    filters,
    issue,
}: WorkProps) {
    const { t } = useLanguage();
    useResultFocus();
    const [draft, setDraft] = useState(filters);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<LabelKey | null>(issue);
    function edit(patch: WorkFilters) {
        setDraft((current) => ({ ...current, ...patch, page: undefined }));
        setProblem(null);
    }
    function run(next: WorkFilters = draft) {
        if (
            next.q &&
            (unsafeKeyword(next.q) ||
                /@|(?:\p{Nd}[\s().+-]*){8}/u.test(next.q.normalize('NFKC')))
        ) {
            setProblem('dsKeyword');
            document.getElementById('find-q')?.focus();
            return;
        }
        const query = Object.fromEntries(
            Object.entries(next).filter(([, value]) =>
                Array.isArray(value) ? value.length : !!value,
            ),
        );
        router.get(work.url(), query, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => {
                requestAnimationFrame(() => {
                    const heading = document.getElementById('work-results');
                    heading?.focus({ preventScroll: true });
                    heading?.scrollIntoView({ block: 'nearest' });
                });
            },
        });
    }
    const shared = { draft, edit, choices, busy, run };
    const filtered = Object.keys(filters).some(
        (key) => key !== 'page' && key !== 'sort',
    );
    return (
        <div className="site-width find-page work-page">
            <Head title={site.fields.findWork} />
            <h1 lang={site.locale}>{site.fields.findWork}</h1>
            <Bar {...shared} places={places} />
            {problem && (
                <p className="find-error" role="alert" data-test="work-error">
                    {t(problem)}
                </p>
            )}
            <div className="find-layout">
                <Sidebar {...shared} dirty={draft !== filters} />
                <section
                    aria-labelledby="work-results"
                    aria-busy={busy}
                    className="min-w-0"
                >
                    <div className="find-toolbar">
                        <h2
                            id="work-results"
                            data-test="work-results"
                            aria-live="polite"
                            tabIndex={-1}
                        >
                            {busy
                                ? t('loading')
                                : results.total === 1
                                  ? t('workOne')
                                  : t('workCount', {
                                        count: results.total,
                                    })}
                        </h2>
                        <Choice
                            name="work-sort"
                            label="findSort"
                            empty={null}
                            options={[
                                ['newest', 'workNewest'],
                                ['oldest', 'workOldest'],
                            ]}
                            value={filters.sort ?? 'newest'}
                            onChange={(sort) =>
                                run({ ...draft, sort, page: undefined })
                            }
                        />
                    </div>
                    <Chips filters={filters} choices={choices} run={run} />
                    {results.items.length ? (
                        <div className="find-grid work-grid">
                            {results.items.map((item) => (
                                <Card key={item.publicId} item={item} />
                            ))}
                        </div>
                    ) : (
                        <div className="find-empty" data-test="work-empty">
                            <SearchX aria-hidden />
                            <h3>{t(filtered ? 'workEmpty' : 'workNone')}</h3>
                            {filtered && (
                                <>
                                    <p>{t('findAdjust')}</p>
                                    <button
                                        className="find-primary"
                                        type="button"
                                        data-test="work-clear"
                                        onClick={() => run({})}
                                    >
                                        {t('findReset')}
                                    </button>
                                </>
                            )}
                        </div>
                    )}
                    <Pagination
                        page={results.page}
                        last={results.last}
                        label={t('rqTitle')}
                        go={(page) => run({ ...filters, page })}
                    />
                </section>
            </div>
            <section className="mt-9 space-y-2 border-t pt-7 text-lg">
                <h2
                    id="sell-your-service"
                    className="text-2xl font-bold"
                    tabIndex={-1}
                >
                    {t('siteSellService')}
                </h2>
                <p lang={site.locale}>{site.fields.workBody}</p>
            </section>
        </div>
    );
}
