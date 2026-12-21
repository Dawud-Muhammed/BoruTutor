import { usePage, useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import InputError from '@/components/input-error';
import { useLanguage } from '@/hooks/use-language';
import { coverage as update } from '@/routes/profile';
import type { LabelKey } from '@/types/workspace';

export default function ServiceArea({
    disabled,
    version,
}: {
    disabled: boolean;
    version: number;
}) {
    const { places, coverage } = usePage<{
        places: LabelKey[];
        coverage: { place: string; radius: number } | null;
    }>().props;
    const { auth } = usePage().props;
    const { t, format } = useLanguage();
    const form = useForm({
        place: coverage?.place ?? '',
        radius: coverage?.radius ?? 5,
        version,
    });
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.transform(({ place, radius }) => ({
                    version,
                    place: place || null,
                    radius: place ? radius : null,
                }));
                form.post(update.url(), {
                    headers: { 'X-Profile-Scope': String(auth.user?.id) },
                    preserveScroll: true,
                    preserveState: 'errors',
                });
            }}
            className="min-w-0 space-y-3 rounded-xl border bg-card p-4"
            data-test="service-area"
        >
            <h2 className="workspace-heading">{t('coverageTitle')}</h2>
            <p id="coverage-hint">{t('coverageHint')}</p>
            <fieldset
                disabled={disabled || form.processing}
                className="grid min-w-0 gap-3 sm:grid-cols-2"
                aria-describedby="coverage-hint"
            >
                <label className="grid min-w-0 gap-2">
                    {t('mapArea')}
                    <select
                        className="workspace-input w-full min-w-0"
                        name="place"
                        value={form.data.place}
                        onChange={(e) => form.setData('place', e.target.value)}
                    >
                        <option value="">{t('coverageNone')}</option>
                        {places.map((p) => (
                            <option key={p} value={p}>
                                {t(p)}
                            </option>
                        ))}
                    </select>
                    <InputError field="place" message={form.errors.place} />
                </label>
                <label className="grid min-w-0 gap-2">
                    {t('findRadius')}
                    <select
                        className="workspace-input w-full min-w-0"
                        name="radius"
                        disabled={!form.data.place}
                        value={form.data.radius}
                        onChange={(e) =>
                            form.setData('radius', Number(e.target.value))
                        }
                    >
                        {[1, 3, 5, 10, 20].map((n) => (
                            <option key={n} value={n}>
                                {format.number(n)} {t('findKm')}
                            </option>
                        ))}
                    </select>
                    <InputError field="radius" message={form.errors.radius} />
                </label>
                <Button
                    type="submit"
                    className="h-auto min-h-11 whitespace-normal"
                >
                    {t('coverageSave')}
                </Button>
            </fieldset>
            {disabled && <p>{t('prSaveFirst')}</p>}
        </form>
    );
}
