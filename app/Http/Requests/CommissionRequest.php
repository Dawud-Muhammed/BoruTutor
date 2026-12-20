<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\TutoringQuote;
use App\Enums\AccountCategory;
use App\Services\Access\AccessAudit;
use App\Support\Localization\FieldMessages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CommissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();

        return $actor?->category === AccountCategory::Owner && $actor->privilegedReady();
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        if ($this->isMethodSafe()) {
            return ['page' => 'sometimes|integer|min:1|max:100000'];
        }
        if ($this->routeIs('owner.commission.publish')) {
            return [
                'review' => ['required', 'string', 'max:4096'],
                'reason' => ['required', 'string', Rule::in(AccessAudit::REASONS)],
            ];
        }

        // Decimal strings only. A 13-digit whole amount also keeps the JSON
        // result inside the browser's exact integer range, including santim.
        $fields = [
            'version' => ['required', 'integer:strict', 'min:0', 'max:2147483646'],
            'policy' => ['required', 'string', 'regex:/^(new|[1-9][0-9]{0,8})$/D'],
            'amount' => ['required', 'string', 'regex:/^(0|[1-9][0-9]{0,12})(\.[0-9]{1,2})?$/D'],
        ];
        if ($this->input('policy') === 'new') {
            $fields['rate'] = ['required', 'string', 'regex:/^((0|[1-9][0-9]?)(\.[0-9]{1,2})?|100(\.0{1,2})?)$/D'];
            $fields['rounding'] = ['required', 'string', Rule::in(TutoringQuote::ROUNDING)];
        }

        return $fields;
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff_key($this->except('_token'), $this->rules())) {
                $validator->errors()->add('form', __('governance.invalidField'));
            }
            if ($this->routeIs('owner.commission.preview') && ! $validator->errors()->has('amount')
                && self::hundredths((string) $this->input('amount')) === 0) {
                $validator->errors()->add('amount', __('commission.feeInvalidAmount'));
            }
        }];
    }

    protected function failedValidation(Validator $validator): never
    {
        abort_if($this->isMethodSafe(), 422);
        if ($this->routeIs('owner.commission.publish')) {
            app(AccessAudit::class)->record($this->user(), 'commission.denied', 'commission', outcome: 'denied');
        }
        $this->attributes->remove('field_messages');
        $field = $validator->errors()->keys()[0];
        throw FieldMessages::failure($field, match ($field) {
            'amount' => 'commission.feeInvalidAmount',
            'rate' => 'commission.feeInvalidRate',
            'policy','version','review' => 'commission.feeStale',
            default => 'governance.invalidField',
        });
    }

    public function amount(): int
    {
        return self::hundredths($this->validated('amount'));
    }

    public function rate(): ?int
    {
        $rate = $this->validated('rate');

        return $rate === null ? null : self::hundredths($rate);
    }

    private static function hundredths(string $value): int
    {
        [$whole, $fraction] = explode('.', $value.'.');

        return 100 * (int) $whole + (int) str_pad($fraction, 2, '0');
    }
}
