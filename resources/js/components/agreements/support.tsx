import { useState } from 'react';
import { useLanguage } from '@/hooks/use-language';
import { Decision } from './decision';
import { card } from './summary';
import { arrangements } from './types';
import type { Arrangement, Controls, Snapshot } from './types';

export function Support({ consent }: { consent: Snapshot['consent'] }) {
    const { t } = useLanguage();
    return (
        <p data-test="agreement-support">
            {consent?.arrangements
                ?.map((value) => t(arrangements[value]))
                .join(' · ') ?? t(consent ? 'observationWithdrawn' : 'agNone')}
        </p>
    );
}

export function Sharing({ controls }: { controls: Controls }) {
    const { desk } = controls;
    const { t } = useLanguage();
    const [selected, select] = useState<Arrangement[]>([]);
    const current = desk.consent;
    const consent = t('agConsent', { tutor: desk.source.tutor });
    return (
        <section className={card + ' space-y-3'}>
            <h2 className="workspace-heading">{t('agSupport')}</h2>
            <Support consent={current} />
            {desk.side === 'customer' &&
                (current ? (
                    <Decision
                        controls={controls}
                        label={t('observationWithdraw')}
                        hint={t('agRevokeHint')}
                        change={{ operation: 'revoke', consent: current.id }}
                    />
                ) : (
                    <details data-test="agreement-consent">
                        <summary className="cursor-pointer font-semibold text-link">
                            {t('agShare')}
                        </summary>
                        <fieldset className="my-3 space-y-1">
                            <legend className="text-sm">{consent}</legend>
                            {(Object.keys(arrangements) as Arrangement[]).map(
                                (value) => (
                                    <label
                                        key={value}
                                        className="flex min-h-11 items-center gap-3 font-medium"
                                    >
                                        <input
                                            type="checkbox"
                                            name="arrangements"
                                            value={value}
                                            className="size-5 shrink-0 accent-primary"
                                            checked={selected.includes(value)}
                                            onChange={(e) =>
                                                select(
                                                    e.target.checked
                                                        ? [...selected, value]
                                                        : selected.filter(
                                                              (code) =>
                                                                  code !==
                                                                  value,
                                                          ),
                                                )
                                            }
                                        />
                                        {t(arrangements[value])}
                                    </label>
                                ),
                            )}
                        </fieldset>
                        <Decision
                            controls={controls}
                            change={{
                                operation: 'share',
                                confirmed: true,
                                consent: desk.consentVersion,
                                arrangements: selected,
                            }}
                            label={t('agShare')}
                            hint={consent}
                            disabled={!selected.length}
                        >
                            <p>
                                {selected
                                    .map((value) => t(arrangements[value]))
                                    .join(' · ')}
                            </p>
                        </Decision>
                    </details>
                ))}
        </section>
    );
}
