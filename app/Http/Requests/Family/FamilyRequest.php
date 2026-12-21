<?php

declare(strict_types=1);

namespace App\Http\Requests\Family;

use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

final class FamilyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && Participation::member($this->user());
    }

    /** @return array<string,string> */
    public function rules(): array
    {
        $key = 'integer:strict|min:1|max:9007199254740991';
        $ref = 'required|string|max:48';

        return match ($this->route()?->getName()) {
            'family.index' => [
                'learner' => 'sometimes|integer|min:1|max:9007199254740991',
                'roster' => 'sometimes|integer|min:1|max:9007199254740991',
                'page' => 'sometimes|integer|min:1|max:1000000',
                'drafts' => 'sometimes|integer|min:1|max:1000000',
                'options' => 'sometimes|integer|min:1|max:1000000',
                'picked' => 'sometimes|array|list|max:20',
                'picked.*' => 'required|integer|min:1|max:9007199254740991|distinct',
            ],
            'family.request' => ['mobile' => 'required|string|max:30'],
            'family.change' => ['operation' => 'required|string|in:accept,decline,cancel,revoke', 'confirmed' => 'required|accepted'],
            'family.save' => [
                'roster' => 'present|nullable|'.$key,
                'version' => 'required|integer:strict|min:0|max:2147483646',
                'format' => $ref,
                'language' => $ref,
                'payer' => 'required|integer:strict|min:0|max:9007199254740991',
                'customer' => 'required|integer:strict|min:0|max:9007199254740991',
                'learners' => 'required|array|list|min:1|max:20',
                'learners.*' => 'required|array:link,grade,subjects',
                'learners.*.link' => 'required|'.$key.'|distinct:strict',
                'learners.*.grade' => $ref,
                'learners.*.subjects' => 'required|array|list|min:1|max:20',
                'learners.*.subjects.*' => $ref,
            ],
            default => [],
        };
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff_key($this->except('_token'), $this->rules())) {
                $validator->errors()->add('form', 'invalid');
            }
        }];
    }

    protected function failedValidation(Validator $validator): never
    {
        if ($this->isMethod('GET')) {
            abort(404);
        }
        $messages = [];
        foreach ($validator->errors()->keys() as $field) {
            $messages[$field] = FieldMessages::text($field, $field === 'mobile' ? 'mobile.invalid' : 'family.familyInvalid');
        }
        throw ValidationException::withMessages($messages);
    }
}
