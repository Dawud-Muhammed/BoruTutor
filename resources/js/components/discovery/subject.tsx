import { BookOpen } from 'lucide-react';
import { useLanguage } from '@/hooks/use-language';
import type { LabelKey } from '@/types/workspace';
import type { SearchFilters } from '@/types/discovery';
import { useSuggestions } from './use-suggestions';

const clean = (term: string) => term.normalize('NFC').trim().toLowerCase();

export function Subject({
    draft,
    subjects,
    edit,
    label = 'siteSubject',
}: {
    draft: Pick<SearchFilters, 'subject' | 'q'>;
    subjects: LabelKey[];
    edit: (change: Pick<SearchFilters, 'subject' | 'q'>) => void;
    label?: LabelKey;
}) {
    const { t } = useLanguage();
    const selected = subjects.find((key) => draft.subject === key);
    const options = subjects.filter((key) =>
        clean(t(key)).includes(clean(draft.q ?? '')),
    );
    const { input, open, active, close, field } = useSuggestions(
        options,
        choose,
        'find-',
    );
    function choose(subject: LabelKey) {
        edit({ subject, q: undefined });
        field.current?.focus();
        close();
    }
    return (
        <div className="find-subject">
            <label className="find-part">
                <BookOpen aria-hidden />
                <span className="find-subject-label">{t(label)}</span>
                <input
                    {...input}
                    maxLength={100}
                    role="combobox"
                    id="find-q"
                    data-test="find-q"
                    autoComplete="off"
                    value={selected ? t(selected) : (draft.q ?? '')}
                    placeholder={t(label)}
                    aria-autocomplete="list"
                    aria-controls="find-suggestions"
                    onChange={(e) =>
                        edit({ q: e.target.value, subject: undefined })
                    }
                />
            </label>
            <ul
                role="listbox"
                aria-label={t('siteLightbox')}
                id="find-suggestions"
                hidden={!open || !options.length}
            >
                {options.map((key) => (
                    <li
                        key={key}
                        id={'find-' + key}
                        role="option"
                        aria-selected={active === key}
                        onMouseDown={(e) => e.preventDefault()}
                        onClick={() => choose(key)}
                    >
                        {t(key)}
                    </li>
                ))}
            </ul>
        </div>
    );
}
