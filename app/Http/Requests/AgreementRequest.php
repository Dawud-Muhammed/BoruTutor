<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\AgreementPrice;
use App\Data\LessonPattern;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

final class AgreementRequest extends ProfileRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        $id = 'required|integer:strict|between:0,9007199254740991';
        $version = 'required|integer:strict|between:0,2147483646';
        $confirm = ['confirmed' => 'required|boolean:strict|accepted'];
        $terms = $this->has('pattern') ? LessonPattern::rules() : AgreementPrice::rules();
        $operations = match ($this->route()?->getName()) {
            'agreements.accept' => ['accept'],
            'agreements.preview' => ['preview'],
            default => ['draft', 'submit', 'changes', 'decline', 'share', 'revoke']
        };

        return ['operation' => ['required', 'string', Rule::in($operations)], 'revision' => $version] + match ($this->input('operation')) {
            'accept' => $confirm,
            'share' => $confirm + ['consent' => $id, 'arrangements' => 'required|array|list|between:1,3',
                'arrangements.*' => 'required|string|distinct:strict|in:written,reading,breaks'],
            'revoke' => ['consent' => $id],
            'preview' => $terms,
            'draft' => $terms + ['consent' => $id],
            'submit' => $terms + ['consent' => $id, 'active' => $version, 'policy' => $version, 'conditions' => $version, 'destination' => $version],
            default => [],
        };
    }

    protected function failedValidation(Validator $validator): never
    {
        $errors = [];
        foreach ($validator->errors()->keys() as $field) {
            $errors[$field] = $field === 'amount' ? 'vRate' : 'vField';
        }
        throw new HttpResponseException(response()->json(['errors' => $errors], 422)->header('Cache-Control', 'private, no-store'));
    }
}
