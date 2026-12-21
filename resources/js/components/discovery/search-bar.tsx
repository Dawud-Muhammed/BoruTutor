import { ChevronDown, MapPin, Radius, Search } from 'lucide-react';
import { useLanguage } from '@/hooks/use-language';
import type { DiscoveryProps, SearchFilters } from '@/types/discovery';
import { Locate } from './locate';
import { Subject } from './subject';
import { hasOrigin } from './use-search';
import type { Edit } from './use-search';

type Props = Pick<DiscoveryProps, 'choices' | 'places'> & {
    draft: SearchFilters;
    edit: Edit;
    busy: boolean;
    submit: () => void;
};

export function SearchBar({
    draft,
    edit,
    busy,
    submit,
    choices,
    places,
}: Props) {
    const { t, format } = useLanguage();
    const local = draft.lat != null;
    const area = places.find((key) => key === draft.area);
    const nearby = local || !!area;
    const distance = (km: number) => format.number(km) + ' ' + t('findKm');
    return (
        <form
            role="search"
            aria-label={t('findTitle')}
            className="find-bar"
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            <Subject draft={draft} subjects={choices.subject} edit={edit} />
            <label className="find-part find-area">
                <MapPin aria-hidden />
                <span aria-hidden>
                    {local
                        ? t('findLocation')
                        : area
                          ? t(area)
                          : draft.format === 'formatOnline'
                            ? t('areaNationwide')
                            : t('siteSearchArea')}
                </span>
                <ChevronDown aria-hidden />
                <select
                    id="find-area"
                    data-test="find-area"
                    aria-label={t('siteArea')}
                    value={
                        local
                            ? 'device'
                            : (draft.area ??
                              (draft.format === 'formatOnline' ? 'online' : ''))
                    }
                    onChange={(e) => {
                        const value = e.target.value;
                        edit({
                            area:
                                value === 'online'
                                    ? undefined
                                    : value || undefined,
                            lat: undefined,
                            lng: undefined,
                            format:
                                value === 'online'
                                    ? 'formatOnline'
                                    : value
                                      ? 'formatInPerson'
                                      : undefined,
                        });
                    }}
                >
                    <option value="">{t('findAny')}</option>
                    <option value="online">{t('areaNationwide')}</option>
                    {local && (
                        <option value="device">{t('findLocation')}</option>
                    )}
                    {places.map((p) => (
                        <option key={p} value={p}>
                            {t(p)}
                        </option>
                    ))}
                </select>
            </label>
            <label className="find-part find-radius" aria-disabled={!nearby}>
                <Radius aria-hidden />
                <span aria-hidden>
                    {nearby ? distance(draft.radius ?? 5) : t('findRadius')}
                </span>
                <ChevronDown aria-hidden />
                <select
                    id="find-radius"
                    data-test="find-radius"
                    aria-label={t('findRadius')}
                    disabled={!hasOrigin(draft)}
                    value={draft.radius ?? 5}
                    onChange={(e) => edit({ radius: Number(e.target.value) })}
                >
                    {[1, 3, 5, 10, 20].map((km) => (
                        <option key={km} value={km}>
                            {distance(km)}
                        </option>
                    ))}
                </select>
            </label>
            <Locate active={local} edit={edit} area={draft.area} />
            <button
                type="submit"
                data-test="find-search"
                className="find-primary"
                disabled={busy}
            >
                <Search aria-hidden />
                {t(busy ? 'loading' : 'siteSearch')}
            </button>
        </form>
    );
}
