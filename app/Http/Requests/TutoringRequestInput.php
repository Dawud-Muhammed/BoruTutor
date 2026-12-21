<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Participation\Participation;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

final class TutoringRequestInput extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && Participation::member($this->user());
    }

    /** @return array<string,string> */
    public function rules(): array
    {
        $version = 'required|integer:strict|between:1,2147483646';

        return match ($this->route()?->getName()) {
            'requests.index' => ['invite' => 'nullable|uuid', 'page' => 'integer|between:1,100000', 'inbox' => 'integer|between:1,100000'],
            'requests.create' => ['tutor' => 'nullable|uuid'],
            'requests.show' => [],
            'requests.store' => ['terms' => 'required|array'],
            'requests.update' => ['terms' => 'required|array', 'version' => $version, 'confirmed' => 'required|accepted'],
            'requests.transition' => ['status' => 'required|in:open,closed,withdrawn', 'version' => $version, 'confirmed' => 'required|accepted'],
            default => [],
        };
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff_key($this->except('_token'), $this->rules())) {
                $validator->errors()->add('form', 'rqInvalid');
            }
        }];
    }

    protected function failedValidation(Validator $validator): never
    {
        if ($this->isMethodSafe()) {
            abort(404);
        }
        throw new HttpResponseException(response()->json(['errors' => ['form' => ['rqInvalid']]], 422));
    }
}
