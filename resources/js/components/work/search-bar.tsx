import {
    ChevronDown,
    GraduationCap,
    MapPin,
    Monitor,
    Search,
} from 'lucide-react';
import { Subject } from '@/components/discovery/subject';
import { useLanguage } from '@/hooks/use-language';
import type { WorkProps } from '@/types/work';
import type { FilterControls } from './filters';

export function Bar({
    draft,
    edit,
    run,
    choices,
    places,
    busy,
}: FilterControls & Pick<WorkProps, 'places'>) {
    const { t } = useLanguage();
    return (
        <form
            role="search"
            aria-label={t('jobsFind')}
            className="find-bar work-bar"
            onSubmit={(event) => {
                event.preventDefault();
                run();
            }}
        >
            <Subject
                draft={draft}
                edit={edit}
                label="workSubject"
                subjects={choices.subject}
            />
            {(
                [
                    ['area', MapPin, 'siteSearchArea', places],
                    ['format', Monitor, 'workTypes', choices.format],
                    ['grade', GraduationCap, 'workGrades', choices.grade],
                ] as const
            ).map(([name, Icon, empty, options]) => {
                const current =
                    name === 'format'
                        ? draft.format?.length === 1
                            ? draft.format[0]
                            : undefined
                        : draft[name];
                const selected = options.find((option) => option === current);
                return (
                    <label key={name} className="find-part find-area">
                        <Icon aria-hidden />
                        <span aria-hidden>{t(selected ?? empty)}</span>
                        <ChevronDown aria-hidden />
                        <select
                            aria-label={t(empty)}
                            disabled={!options.length}
                            data-test={'work-' + name}
                            value={current ?? ''}
                            onChange={(event) => {
                                const value = event.target.value;
                                edit(
                                    name === 'format'
                                        ? {
                                              format: value
                                                  ? [value]
                                                  : undefined,
                                          }
                                        : { [name]: value || undefined },
                                );
                            }}
                        >
                            <option value="">{t(empty)}</option>
                            {options.map((option) => (
                                <option key={option} value={option}>
                                    {t(option)}
                                </option>
                            ))}
                        </select>
                    </label>
                );
            })}
            <button
                type="submit"
                data-test="work-search"
                disabled={busy}
                className="find-primary"
            >
                <Search aria-hidden />
                {t(busy ? 'loading' : 'siteSearch')}
            </button>
        </form>
    );
}
