<?php

declare(strict_types=1);

namespace App\Http\Requests\Observation;

use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

final class ObservationForm extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && Participation::member($this->user());
    }

    /** @return array<string,string> */
    public function rules(): array
    {
        $confirm = ['confirmed' => 'required|accepted'];

        return match ($this->route()?->getName()) {
            'observation.index' => ['page' => 'sometimes|integer|min:1|max:100000'],
            'observation.request' => $confirm,
            'observation.respond' => $confirm + ['operation' => 'required|string|in:accept,decline,withdraw,cancel'],
            default => abort(403),
        };
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff_key($this->except('_token'), $this->rules())) {
                $validator->errors()->add('form', __('observation.observationInvalid'));
            }
        }];
    }

    protected function failedValidation(Validator $validator): never
    {
        abort_if($this->isMethodSafe(), 422);
        throw FieldMessages::failure('form', 'observation.observationInvalid');
    }
}
