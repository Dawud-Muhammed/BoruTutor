<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

final class InboxRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $this->routeIs('notifications.index')) {
            abort_unless($this->header('X-Inbox-Scope') === (string) $user?->getAuthIdentifier(), 409);
        }

        return $user?->can('manage', $user) === true;
    }

    /** @return array<string, string> */
    public function rules(): array
    {
        return ['page' => 'sometimes|integer|min:1|max:100000'];
    }

    protected function failedValidation(Validator $validator): never
    {
        abort(422);
    }
}
