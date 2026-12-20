import { useFormContext } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import InputError from '@/components/input-error';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';

const digits = 6;

export default function CodeField({
    label,
    required = true,
}: {
    label: string;
    required?: boolean;
}) {
    const error = useFormContext<{ code: string }>()?.errors.code;
    return (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor="code">{label}</Label>
            <InputOTP
                id="code"
                name="code"
                inputMode="numeric"
                autoComplete="one-time-code"
                maxLength={digits}
                pattern={REGEXP_ONLY_DIGITS}
                required={required}
                pasteTransformer={(value) => value.replace(/[\s-]/g, '')}
                aria-invalid={!!error}
                aria-describedby={error ? 'code-error' : undefined}
                containerClassName="w-full"
            >
                <InputOTPGroup
                    className="grid w-full grid-cols-6 gap-1.5 sm:gap-2"
                    aria-hidden="true"
                >
                    {Array.from({ length: digits }, (_, index) => (
                        <InputOTPSlot
                            key={index}
                            index={index}
                            className="h-14 w-full rounded-md border text-xl font-semibold"
                        />
                    ))}
                </InputOTPGroup>
            </InputOTP>
            <InputError field="code" id="code-error" message={error} />
        </div>
    );
}
