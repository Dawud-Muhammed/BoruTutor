import { Link, router } from '@inertiajs/react';
import { useEffect } from 'react';
import Bookmark from '@/components/discovery/bookmark';
import { CompareBar, useComparison } from '@/components/discovery/compare';
import { Pagination } from '@/components/discovery/pagination';
import TutorCard from '@/components/discovery/tutor-card';
import { Frame } from '@/components/workspace/presentation';
import { useResultFocus } from '@/hooks/use-result-focus';
import { useLanguage } from '@/hooks/use-language';
import { index } from '@/routes/bookmarks';
import { index as discover } from '@/routes/discovery';
import type { SearchResults } from '@/types/discovery';

type Props = {
    results: SearchResults;
    unavailable: string[];
    savedPage: number;
    lastPage: number;
};
export default function Saved({
    results,
    unavailable,
    savedPage,
    lastPage,
}: Props) {
    const { t, format } = useLanguage();
    useResultFocus();
    const selection = useComparison();
    useEffect(() => {
        function changed() {
            router.reload({
                only: ['results', 'unavailable', 'savedPage', 'lastPage'],
            });
        }
        window.addEventListener('discovery:saved', changed);
        return () => window.removeEventListener('discovery:saved', changed);
    }, []);
    return (
        <Frame
            title={t('savedTutors')}
            tools={
                <Link href={discover.url()} className="action-link">
                    {t('findTitle')}
                </Link>
            }
        >
            <CompareBar {...selection} />
            {!results.total && !unavailable.length && (
                <p role="status">{t('savedEmpty')}</p>
            )}
            <div className="find-grid">
                {results.tutors.map((tutor) => (
                    <TutorCard
                        key={tutor.publicId}
                        heading="h2"
                        tutor={tutor}
                        ids={selection.ids}
                        toggle={selection.toggle}
                    />
                ))}
                {unavailable.map((id, i) => (
                    <div
                        key={id}
                        data-test="saved-unavailable"
                        className="flex items-center justify-between gap-2 rounded-xl border bg-card p-4"
                    >
                        <p>{t('savedMissing')}</p>
                        <Bookmark
                            name={format.number(i + 1)}
                            publicId={id}
                            initial
                        />
                    </div>
                ))}
            </div>
            <Pagination
                page={savedPage}
                last={lastPage}
                go={(page) =>
                    router.get(index.url(), { page }, { preserveState: true })
                }
            />
        </Frame>
    );
}
