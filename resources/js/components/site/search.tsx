import { Link, router } from '@inertiajs/react';
import { BookOpen, ChevronDown, MapPin, Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { unsafeKeyword } from '@/components/discovery/use-search';
import { useSuggestions } from '@/components/discovery/use-suggestions';
import { useLanguage } from '@/hooks/use-language';
import { index as discovery } from '@/routes/discovery';
import type { LabelKey } from '@/types/workspace';
import { useSite } from './site';

type Props = { subjects: LabelKey[]; areas: LabelKey[] };

export default function TutorSearch({ subjects, areas }: Props) {
    const { site } = useSite();
    const { t } = useLanguage();
    const [chosen, choose] = useState<LabelKey>();
    const [term, type] = useState('');
    const [area, setArea] = useState<LabelKey>();
    const [invalid, report] = useState(false);
    const label = (key: LabelKey) =>
        t(key === 'subjectEnglish' ? 'teachEnglish' : key);
    const value = chosen ? label(chosen) : term;
    const normalize = (text: string) =>
        text.trim().normalize('NFC').toLowerCase();
    const options = subjects.filter(
        (key) => chosen || normalize(label(key)).includes(normalize(term)),
    );
    const { input, open, active, close, field } = useSuggestions(
        options,
        select,
        'option-',
    );
    const localArea = area && areas.includes(area) ? area : undefined;
    function results(subject?: LabelKey, keyword?: string) {
        const location =
            localArea === 'areaNationwide'
                ? { format: 'formatOnline' }
                : localArea
                  ? { format: 'formatInPerson', area: localArea, radius: 5 }
                  : {};
        return discovery.url({
            query: { subject, q: keyword || undefined, ...location },
        });
    }
    function select(key: LabelKey) {
        choose(key);
        type('');
        close();
        report(false);
        field.current?.focus();
    }
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const subject =
            chosen ??
            subjects.find((key) => normalize(label(key)) === normalize(term));
        close();
        const keyword = subject ? '' : term.trim().normalize('NFC');
        if (unsafeKeyword(keyword)) {
            report(true);
            field.current?.focus();
            return;
        }
        router.get(results(subject, keyword));
    }
    const popular = site?.popular.filter((key) => subjects.includes(key)) ?? [];
    return (
        <form
            id="search"
            role="search"
            aria-label={t('siteSearchArea')}
            onSubmit={submit}
            noValidate
        >
            <div className="site-search">
                <div className="subject-field">
                    <BookOpen aria-hidden />
                    <div className="subject-entry">
                        <span
                            aria-hidden
                            className="subject-label"
                            data-empty={!value}
                        >
                            {value || t('siteSubject')}
                        </span>
                        <input
                            {...input}
                            name="subject"
                            maxLength={100}
                            role="combobox"
                            aria-label={t('siteSubject')}
                            aria-invalid={invalid}
                            aria-describedby={
                                invalid ? 'search-feedback' : undefined
                            }
                            autoComplete="off"
                            aria-controls="subjects"
                            aria-autocomplete="list"
                            value={value}
                            onChange={(event) => {
                                type(event.target.value);
                                choose(undefined);
                                report(false);
                            }}
                        />
                    </div>
                    <div className="site-options" hidden={!open}>
                        <ul
                            role="listbox"
                            id="subjects"
                            aria-label={t('siteLightbox')}
                        >
                            {options.map((code) => (
                                <li
                                    key={code}
                                    id={'option-' + code}
                                    role="option"
                                    aria-selected={active === code}
                                    onMouseDown={(e) => e.preventDefault()}
                                    onClick={() => select(code)}
                                >
                                    {label(code)}
                                </li>
                            ))}
                        </ul>
                        {!options.length && (
                            <p role="status" className="p-2">
                                {t('siteNoMatches')}
                            </p>
                        )}
                    </div>
                </div>
                <label className="area-field">
                    <MapPin aria-hidden />
                    <span aria-hidden>
                        {localArea ? t(localArea) : t('siteSearchArea')}
                    </span>
                    <ChevronDown aria-hidden />
                    <select
                        name="area"
                        aria-label={t('siteArea')}
                        value={localArea ?? ''}
                        onChange={(e) => {
                            setArea(
                                areas.find((key) => key === e.target.value),
                            );
                        }}
                    >
                        <option value="">{t('findAny')}</option>
                        {areas.map((code) => (
                            <option key={code} value={code}>
                                {t(code)}
                            </option>
                        ))}
                    </select>
                </label>
                <button type="submit">
                    <Search aria-hidden />
                    {site?.fields.searchLabel ?? t('siteSearch')}
                </button>
            </div>
            {popular.length > 0 && (
                <div className="popular">
                    <strong>{t('sitePopular')}</strong>
                    {popular.map((code) => (
                        <Link
                            key={code}
                            data-subject={code}
                            href={results(code)}
                        >
                            {label(code)}
                        </Link>
                    ))}
                </div>
            )}
            <div
                role="status"
                aria-live="polite"
                id="search-feedback"
                className="text-base font-medium"
            >
                {invalid && <p className="mt-3">{t('dsKeyword')}</p>}
            </div>
        </form>
    );
}
