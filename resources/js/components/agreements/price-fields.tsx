import { TextField } from '@/components/profiles/fields';
import { units } from '@/components/profiles/lessons';
import type { Unit } from '@/components/profiles/lessons';
import WrappingSelect from '@/components/shared/wrapping-select';
import { useLanguage } from '@/hooks/use-language';
import { card, grid } from './summary';
import type { Desk, Terms } from './types';

type Props = {
    terms: Terms;
    desk: Desk;
    patch: (terms: Partial<Terms>) => void;
};
export function PriceFields({ terms, desk, patch }: Props) {
    const { t } = useLanguage();
    const { unit, lessons } = terms;
    const single = lessons.length === 1;
    return (
        <section className={card + ' space-y-4'}>
            <h2 className="workspace-heading">{t('agPrice')}</h2>
            <p className="text-sm">
                {t('ofSchedule')} · <bdi>{desk.source.schedule}</bdi>
            </p>
            <div className={grid}>
                <label className="grid min-w-0 content-start gap-2 text-sm font-medium">
                    {t('prUnit')}
                    <WrappingSelect
                        name="unit"
                        id="pr-unit"
                        label={t(units[unit])}
                        value={unit}
                        onChange={(event) => {
                            const value = event.target.value as Unit;
                            patch({
                                unit: value,
                                frequency:
                                    value === 'week'
                                        ? lessons.length
                                        : terms.frequency,
                            });
                        }}
                    >
                        {(Object.keys(units) as Unit[]).map((value) => (
                            <option value={value} key={value}>
                                {t(units[value])}
                            </option>
                        ))}
                    </WrappingSelect>
                </label>
                {desk.voluntary ? (
                    <p>{t('feeFree')}</p>
                ) : (
                    <TextField
                        name="amount"
                        label={t('ofAmount')}
                        hint={t('feeFormat')}
                        value={terms.amount}
                        inputMode="decimal"
                        maxLength={16}
                        update={(amount) => patch({ amount })}
                    />
                )}
            </div>
            {!desk.voluntary && desk.source.learners.length > 1 && (
                <label className="grid min-w-0 gap-2 text-sm font-medium">
                    {t('workLearners')} · {desk.source.learners.length}
                    <WrappingSelect
                        name="per_person"
                        id="pr-per_person"
                        label={t(terms.per_person ? 'rqPer' : 'rqFlat')}
                        value={String(terms.per_person)}
                        onChange={(event) =>
                            patch({ per_person: event.target.value === 'true' })
                        }
                    >
                        <option value="false">{t('rqFlat')}</option>
                        <option value="true">{t('rqPer')}</option>
                    </WrappingSelect>
                </label>
            )}
            {!desk.voluntary && !single && (
                <fieldset className="min-w-0 space-y-1">
                    <legend className="text-sm font-semibold">
                        {t('agGrouping')}
                    </legend>
                    {(['together', 'separate'] as const).map((value) => (
                        <label
                            key={value}
                            className="flex min-h-11 items-center gap-3 text-sm"
                        >
                            <input
                                className="size-5 shrink-0 accent-primary"
                                type="radio"
                                name="grouping"
                                value={value}
                                checked={terms.grouping === value}
                                onChange={() => patch({ grouping: value })}
                            />
                            {t(
                                value === 'together'
                                    ? 'agTogether'
                                    : 'agSeparate',
                            )}
                        </label>
                    ))}
                </fieldset>
            )}
        </section>
    );
}
