import { Link, router } from '@inertiajs/react';
import { CalendarCheck } from 'lucide-react';
import { useRef, useState } from 'react';
import { card } from '@/components/agreements/summary';
import { post, useRead } from '@/components/agreements/transport';
import type { Fault } from '@/components/agreements/transport';
import { Lesson } from '@/components/bookings/appointment';
import { Context } from '@/components/bookings/context';
import { Confirmation } from '@/components/bookings/decision';
import { denied, Feedback } from '@/components/bookings/feedback';
import { selectable, UnitChoice } from '@/components/bookings/unit';
import type { Preview } from '@/components/bookings/types';
import { CalendarSwitcher } from '@/components/shared/display-controls';
import { Frame } from '@/components/workspace/presentation';
import { useLanguage } from '@/hooks/use-language';
import { index, preview, reserve, show } from '@/routes/bookings';

export default function Review({ publicId }: { publicId: string }) {
    return <Reservation key={publicId} publicId={publicId} />;
}
function Reservation({ publicId }: { publicId: string }) {
    const { t } = useLanguage();
    const { result, reload, scope } = useRead<Preview>(preview.url(publicId));
    const [fault, fail] = useState<Fault>();
    const notice = result?.fault ?? fault;
    return (
        <Frame
            title={
                result?.data && !denied(notice)
                    ? result.data.title
                    : t('bkReservation')
            }
            pageTitle={t('bkReservation')}
            parent={{ name: t('bkTitle'), url: index.url() }}
            tools={<CalendarSwitcher />}
        >
            <Feedback
                notice={notice}
                refresh={() => {
                    fail(undefined);
                    reload();
                }}
            />
            {!result && <p role="status">{t('loading')}</p>}
            {result?.data && !denied(notice) && (
                <Selection data={result.data} scope={scope} fail={fail} />
            )}
        </Frame>
    );
}
function Selection({
    data,
    scope,
    fail,
}: {
    data: Preview;
    scope: string;
    fail: (fault?: Fault) => void;
}) {
    const { t, format } = useLanguage();
    const [selected, choose] = useState(() =>
        data.units
            .filter(selectable)
            .slice(0, 1)
            .map((u) => u.unit),
    );
    const [busy, setBusy] = useState(false);
    const lock = useRef(false);
    const [operationId, setId] = useState(() => crypto.randomUUID());
    const [saved, setSaved] = useState<string[]>();
    const units = data.units.filter((row) => selected.includes(row.unit));
    const renewals = units.filter((row) => row.renewal);
    const hint =
        data.total === 0
            ? t('bkFree')
            : data.expiryMinutes
              ? t('bkHold', { count: data.expiryMinutes })
              : t('bkPolicy');
    async function confirm() {
        if (!units.length || lock.current) return;
        lock.current = true;
        setBusy(true);
        fail();
        const response = await post<{ bookings: string[] }>(
            reserve.url(data.agreement),
            scope,
            {
                revision: data.revision,
                units: units.map((row) => row.unit),
                operationId,
                renewals: renewals.length
                    ? Object.fromEntries(
                          renewals.map((row) => [row.unit, row.renewal]),
                      )
                    : [],
                confirmed: true,
            },
        );
        if (response.data) {
            setSaved(response.data.bookings);
            if (response.data.bookings.length === 1)
                router.visit(show.url(response.data.bookings[0]));
            return;
        }
        fail(response.fault);
        setBusy(false);
        lock.current = false;
    }
    return (
        <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)]">
            <section
                className={card + ' space-y-4'}
                data-test="booking-preview"
            >
                <h2 className="workspace-heading">{t('bkReservation')}</h2>
                <p className="font-medium text-link">
                    {t('agAccepted')} · {t('rqRevision')}{' '}
                    {format.number(data.revision)} · {data.timezone}
                </p>
                {saved ? (
                    <div
                        role="status"
                        className="space-y-2"
                        data-test="booking-saved"
                    >
                        <h3 className="font-semibold text-success">
                            {t('vSaved')}
                        </h3>
                        {saved.map((id) => (
                            <Link
                                className="action-link block py-2"
                                href={show.url(id)}
                                key={id}
                            >
                                {t('bkDetails')} #{id.slice(0, 8)}
                            </Link>
                        ))}
                    </div>
                ) : (
                    <>
                        <p>{hint}</p>
                        <fieldset className="space-y-3" disabled={busy}>
                            <legend className="pb-2 text-sm text-muted-foreground">
                                {t('bkUnitHint')}
                            </legend>
                            {data.units.map((row) => (
                                <UnitChoice
                                    key={row.unit}
                                    unit={row}
                                    checked={selected.includes(row.unit)}
                                    onChange={() => {
                                        choose(
                                            selected.includes(row.unit)
                                                ? selected.filter(
                                                      (n) => n !== row.unit,
                                                  )
                                                : [...selected, row.unit],
                                        );
                                        setId(crypto.randomUUID());
                                        fail();
                                    }}
                                />
                            ))}
                        </fieldset>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="font-semibold">
                                {t('selected')} · {format.number(units.length)}
                            </p>
                            <Confirmation
                                id="reserve"
                                label={t(
                                    renewals.length ? 'bkRenew' : 'bkReserve',
                                )}
                                hint={hint}
                                primary
                                disabled={
                                    busy ||
                                    !units.length ||
                                    (!data.expiryMinutes && data.total !== 0)
                                }
                                onConfirm={() => void confirm()}
                            >
                                <p className="font-bold">
                                    <CalendarCheck
                                        className="me-2 inline size-5 text-link"
                                        aria-hidden
                                    />
                                    {data.title} · {data.tutor}
                                </p>
                                <p>
                                    {t('rqRevision')}{' '}
                                    {format.number(data.revision)} ·{' '}
                                    {data.timezone}
                                </p>
                                {units.map((row) => (
                                    <div
                                        key={row.unit}
                                        className="space-y-2 border-t pt-3"
                                    >
                                        <h3 className="font-bold">
                                            {row.total === 0
                                                ? t('volunteer')
                                                : t('bkUnit') +
                                                  ' ' +
                                                  format.number(
                                                      row.unit + 1,
                                                  )}{' '}
                                            · {format.etb(row.total)}
                                        </h3>
                                        {row.sessions.map((lesson) => (
                                            <Lesson
                                                key={lesson.session}
                                                lesson={lesson}
                                            />
                                        ))}
                                    </div>
                                ))}
                            </Confirmation>
                        </div>
                    </>
                )}
            </section>
            <Context source={data} />
        </div>
    );
}
