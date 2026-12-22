import '../../../css/pagination.css';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useLanguage } from '@/hooks/use-language';

export function Pagination({
    page,
    last,
    go,
    label,
}: {
    label?: string;
    page: number;
    last: number;
    go: (page: number) => void;
}) {
    const { t, format } = useLanguage();
    if (last < 2) return null;
    const first = Math.min(Math.max(page - 2, 1), Math.max(last - 4, 1));
    const numbers = Array.from(
        { length: Math.min(5, last) },
        (_, i) => first + i,
    );
    return (
        <nav className="find-pages" aria-label={label ?? t('findResults')}>
            <button
                type="button"
                aria-label={t('previous')}
                disabled={page === 1}
                onClick={() => go(page - 1)}
            >
                <ChevronLeft aria-hidden />
            </button>
            {numbers.map((n) => (
                <button
                    type="button"
                    key={n}
                    data-test={'find-page-' + n}
                    aria-current={n === page ? 'page' : undefined}
                    aria-label={t('page') + ' ' + format.number(n)}
                    onClick={() => go(n)}
                >
                    {format.number(n)}
                </button>
            ))}
            <button
                type="button"
                aria-label={t('next')}
                disabled={page === last}
                onClick={() => go(page + 1)}
            >
                <ChevronRight aria-hidden />
            </button>
        </nav>
    );
}
