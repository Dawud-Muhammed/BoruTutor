<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\MessageContent;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

final class MessageRequest extends ProfileRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        $cursor = ['bail', 'string', 'regex:/^[1-9]\d{0,18}$/D', static function (string $key, mixed $value, callable $fail): void {
            if ((string) (int) $value !== $value) {
                $fail('msgInvalid');
            }
        }];

        return match ($this->route()?->getName()) {
            'messages.listing','messages.contexts' => ['page' => 'integer:strict|between:1,100000'],
            'messages.open' => ['kind' => 'required|string|in:invitation,proposal,booking',
                'context' => $this->input('kind') === 'booking' ? 'required|string|uuid' : ['required', ...$cursor]],
            'messages.history' => ['before' => ['sometimes', 'prohibits:after', ...$cursor], 'after' => ['sometimes', ...$cursor]],
            'messages.send' => ['body' => 'nullable|string|max:'.MessageContent::CHARACTERS, 'operationId' => 'required|string|uuid',
                'attachments' => 'array|list|max:'.MessageContent::FILES, 'attachments.*' => 'required|string|uuid|distinct:strict'],
            'messages.read' => ['message' => ['required', ...$cursor]],
            'messages.upload' => ['file' => 'required|file'],
            default => [],
        };
    }

    protected function failedValidation(Validator $validator): never
    {
        $errors = [];
        foreach ($validator->errors()->keys() as $field) {
            $errors[in_array($field, ['body', 'file', 'attachments'], true) ? $field : 'form'] = $field === 'file' ? 'msgFile' : 'msgInvalid';
        }
        throw new HttpResponseException(response()->json(['errors' => $errors], 422)->header('Cache-Control', 'private, no-store'));
    }
}
