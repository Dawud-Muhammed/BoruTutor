import { Calculator as CalculatorIcon } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import Calculation, {
    roundingLabels,
} from '@/components/workspace/commission-breakdown';
import type {
    Policy,
    Quote,
} from '@/components/workspace/commission-breakdown';
import ConfirmChange from '@/components/workspace/confirm-change';
import { useLanguage } from '@/hooks/use-language';
import { requestHeaders } from '@/lib/http';
import { commission } from '@/routes/owner';
import { preview, publish } from '@/routes/owner/commission';

const invalid = {
    rate: 'feeInvalidRate',
    amount: 'feeInvalidAmount',
    rounding: 'feeChoose',
    policy: 'feeStale',
    version: 'feeStale',
} as const;

// A fast preview can finish before React attaches the error or result panel.
function focusFeedback(panel: HTMLDivElement | null) {
    panel?.focus();
}

export default function Calculator({
    version,
    policies,
}: {
    version: number;
    policies: Policy[];
}) {
    const { t, format } = useLanguage();
    const [policy, setPolicy] = useState('new');
    const [rate, setRate] = useState('');
    const [rounding, setRounding] = useState('');
    const [amount, setAmount] = useState('');
    const [result, setResult] = useState<Quote>();
    const [problem, setProblem] = useState<
        keyof typeof invalid | 'failed' | 'confirmHint'
    >();
    const [busy, setBusy] = useState(false);
    const historical = policies.find((item) => String(item.id) === policy);

    async function calculate() {
        if (busy) return;
        setBusy(true);
        setResult(undefined);
        setProblem(undefined);
        try {
            const response = await fetch(preview.url(), {
                method: 'POST',
                headers: requestHeaders(),
                redirect: 'error',
                body: JSON.stringify({
                    version,
                    policy,
                    amount,
                    ...(!historical && { rate, rounding }),
                }),
            });
            if (response.status === 423) {
                setProblem('confirmHint');
                return;
            }
            const data = await response.json();
            if (!response.ok) {
                const field = Object.keys(invalid).find(
                    (key) => data.errors?.[key],
                );
                setProblem(
                    (field as keyof typeof invalid | undefined) ?? 'failed',
                );
            } else {
                setResult(data);
            }
        } catch {
            setProblem('failed');
        } finally {
            setBusy(false);
        }
    }

    function issue(field: keyof typeof invalid) {
        return {
            'aria-invalid': problem === field,
            'aria-describedby': problem === field ? 'fee-error' : 'fee-format',
            'data-test': 'fee-' + field,
        };
    }

    return (
        <section className="section">
            <div className="flex flex-wrap items-center gap-2">
                <CalculatorIcon className="size-5 text-link" aria-hidden />
                <h2 className="workspace-heading">{t('feeCalculator')}</h2>
            </div>
            <div className="grid gap-6 xl:grid-cols-2">
                <form
                    className="min-w-0 space-y-4"
                    noValidate
                    onChange={() => {
                        setResult(undefined);
                        setProblem(undefined);
                    }}
                    onSubmit={(event) => {
                        event.preventDefault();
                        void calculate();
                    }}
                >
                    <fieldset disabled={busy} className="form-stack">
                        <legend className="sr-only">
                            {t('feeCalculator')}
                        </legend>
                        <div className="grid min-w-0 gap-2">
                            <Label htmlFor="fee-policy">{t('feePolicy')}</Label>
                            <select
                                className="workspace-input"
                                id="fee-policy"
                                value={policy}
                                {...issue('policy')}
                                onChange={(event) =>
                                    setPolicy(event.target.value)
                                }
                            >
                                <option value="new">
                                    {t('feeNew')} · {format.number(version + 1)}
                                </option>
                                {policies.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {t('revision')} {format.number(item.id)}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <p
                            id="fee-format"
                            className="text-sm text-muted-foreground"
                        >
                            {t('feeFormat')}
                        </p>
                        <div className="grid min-w-0 gap-2">
                            <Label htmlFor="fee-rate">{t('feeRate')}</Label>
                            <Input
                                id="fee-rate"
                                {...issue('rate')}
                                inputMode="decimal"
                                required
                                autoComplete="off"
                                disabled={!!historical}
                                value={
                                    historical
                                        ? String(historical.rateBps / 100)
                                        : rate
                                }
                                onChange={(event) =>
                                    setRate(event.target.value)
                                }
                            />
                        </div>
                        <div className="grid min-w-0 gap-2">
                            <Label htmlFor="fee-rounding">
                                {t('feeRounding')}
                            </Label>
                            <select
                                className="workspace-input"
                                id="fee-rounding"
                                {...issue('rounding')}
                                required
                                disabled={!!historical}
                                value={historical?.rounding ?? rounding}
                                onChange={(event) =>
                                    setRounding(event.target.value)
                                }
                            >
                                <option value="" disabled>
                                    {t('feeChoose')}
                                </option>
                                {Object.entries(roundingLabels).map(
                                    ([value, key]) => (
                                        <option key={value} value={value}>
                                            {t(key)}
                                        </option>
                                    ),
                                )}
                            </select>
                        </div>
                        <div className="grid min-w-0 gap-2">
                            <Label htmlFor="fee-amount">{t('feeSample')}</Label>
                            <Input
                                id="fee-amount"
                                {...issue('amount')}
                                inputMode="decimal"
                                required
                                autoComplete="off"
                                value={amount}
                                onChange={(event) =>
                                    setAmount(event.target.value)
                                }
                            />
                        </div>
                    </fieldset>
                    {problem && (
                        <div
                            ref={focusFeedback}
                            tabIndex={-1}
                            role="alert"
                            id="fee-error"
                            data-test="fee-error"
                            className="text-destructive-foreground"
                        >
                            {t(
                                problem === 'failed' ||
                                    problem === 'confirmHint'
                                    ? problem
                                    : invalid[problem],
                            )}
                            {problem === 'confirmHint' && (
                                <a
                                    className="action-link block min-h-7"
                                    href={commission.url()}
                                >
                                    {t('confirmPassword')}
                                </a>
                            )}
                        </div>
                    )}
                    <Button
                        data-test="fee-preview"
                        type="submit"
                        disabled={busy}
                    >
                        {t(busy ? 'loading' : 'feePreview')}
                    </Button>
                </form>
                <div className="min-w-0 space-y-5 self-start rounded-lg bg-muted p-4 sm:p-6">
                    <h3 className="font-bold text-link">{t('feeBreakdown')}</h3>
                    <div
                        role="status"
                        aria-atomic="true"
                        tabIndex={-1}
                        ref={result ? focusFeedback : undefined}
                    >
                        {result ? (
                            <Calculation quote={result} />
                        ) : (
                            t('feeBasis')
                        )}
                    </div>
                    <p className="text-sm">{t('feeRoute')}</p>
                    <p className="text-sm">{t('feeFree')}</p>
                    {result?.review && (
                        <ConfirmChange
                            test="fee-publish"
                            title={t('feePublish')}
                            hint={t('feeConfirm')}
                            url={publish.url()}
                            payload={{ review: result.review }}
                            preview={<Calculation quote={result} />}
                        />
                    )}
                </div>
            </div>
        </section>
    );
}
