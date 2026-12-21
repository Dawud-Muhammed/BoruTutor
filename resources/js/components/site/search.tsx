import { BookOpen, ChevronDown, MapPin, Search } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { useLanguage } from '@/hooks/use-language';
import type { LabelKey } from '@/types/workspace';
import { useSite } from './site';

type Props = { subjects: LabelKey[]; areas: LabelKey[] };

export default function TutorSearch({ subjects, areas }: Props) {
    const { site } = useSite();
    const { t } = useLanguage();
    const field = useRef<HTMLInputElement>(null);
    const [chosen, choose] = useState<LabelKey>();
    const [term, type] = useState('');
    const [area, setArea] = useState(
        areas.includes('areaBahirDar') ? 'areaBahirDar' : areas[0],
    );
    const [open, expand] = useState(false);
    const [index, highlight] = useState(-1);
    const [feedback, report] = useState<'siteChoose' | 'siteUnavailable'>();
    const label = (key: LabelKey) =>
        t(key === 'subjectEnglish' ? 'teachEnglish' : key);
    const value = chosen ? label(chosen) : term;
    const normalize = (text: string) =>
        text.trim().normalize('NFC').toLowerCase();
    const options = subjects.filter(
        (key) => chosen || normalize(label(key)).includes(normalize(term)),
    );
    const active = open && options[index];
    const localArea = areas.includes(area) ? area : areas[0];
    function select(key: LabelKey) {
        choose(key);
        type('');
        highlight(-1);
        expand(false);
        report(undefined);
        field.current?.focus();
    }
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const subject =
            chosen ??
            subjects.find((key) => normalize(label(key)) === normalize(term));
        expand(false);
        if (!subject || !subjects.includes(subject) || !localArea) {
            report('siteChoose');
            field.current?.focus();
            return;
        }
        choose(subject);
        type('');
        // Stable criteria for discovery. No matching or personal location is inferred.
        report('siteUnavailable');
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
                            ref={field}
                            name="subject"
                            maxLength={80}
                            role="combobox"
                            aria-label={t('siteSubject')}
                            aria-invalid={feedback === 'siteChoose'}
                            aria-describedby={
                                feedback ? 'search-feedback' : undefined
                            }
                            autoComplete="off"
                            aria-expanded={open}
                            aria-controls="subjects"
                            aria-autocomplete="list"
                            aria-activedescendant={
                                active ? 'option-' + active : undefined
                            }
                            value={value}
                            onClick={() => {
                                field.current?.select();
                                expand(true);
                            }}
                            onBlur={() => {
                                expand(false);
                                highlight(-1);
                            }}
                            onChange={(event) => {
                                type(event.target.value);
                                choose(undefined);
                                expand(true);
                                highlight(-1);
                                report(undefined);
                            }}
                            onKeyDown={(event) => {
                                if (event.nativeEvent.isComposing) return;
                                if (event.key === 'Escape') {
                                    expand(false);
                                    highlight(-1);
                                }
                                if (event.key === 'Enter' && active) {
                                    event.preventDefault();
                                    select(active);
                                }
                                if (
                                    event.key === 'ArrowDown' ||
                                    event.key === 'ArrowUp'
                                ) {
                                    event.preventDefault();
                                    expand(true);
                                    const next =
                                        event.key === 'ArrowDown'
                                            ? Math.min(
                                                  index + 1,
                                                  options.length - 1,
                                              )
                                            : index < 1
                                              ? options.length - 1
                                              : index - 1;
                                    highlight(next);
                                    requestAnimationFrame(() =>
                                        document
                                            .getElementById(
                                                'option-' + options[next],
                                            )
                                            ?.scrollIntoView({
                                                block: 'nearest',
                                            }),
                                    );
                                }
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
                        {localArea ? t(localArea) : t('siteArea')}
                    </span>
                    <ChevronDown aria-hidden />
                    <select
                        name="area"
                        aria-label={t('siteArea')}
                        value={localArea ?? ''}
                        onChange={(e) => {
                            setArea(
                                areas.find((key) => key === e.target.value) ??
                                    areas[0],
                            );
                            report(undefined);
                        }}
                    >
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
                        <button
                            type="button"
                            key={code}
                            aria-pressed={chosen === code}
                            data-subject={code}
                            onClick={() => select(code)}
                        >
                            {label(code)}
                        </button>
                    ))}
                </div>
            )}
            <div
                role="status"
                aria-live="polite"
                id="search-feedback"
                className="text-base font-medium"
            >
                {feedback && <p className="mt-3">{t(feedback)}</p>}
            </div>
        </form>
    );
}
