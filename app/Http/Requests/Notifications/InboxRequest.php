<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use App\Data\NoticeCategories;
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

    /** @return array<string,string> */
    public function rules(): array
    {
        $categories = implode(',', array_keys(NoticeCategories::OPTIONAL));

        return match ($this->route()?->getName()) {
            'notifications.index','notifications.history' => ['page' => 'sometimes|integer|min:1|max:100000', 'category' => "sometimes|string|in:essential,$categories", 'state' => 'sometimes|string|in:read,unread'],
            'notifications.all' => ['through' => 'required|string|max:90'],
            'notifications.preferences' => ['preference' => "required|string|in:$categories", 'enabled' => 'required|boolean:strict'],
            default => [],
        };
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $v): void {
            if (array_diff_key($this->except('_token'), $this->rules())) {
                $v->errors()->add('form', 'invalid');
            }
        }];
    }

    protected function failedValidation(Validator $validator): never
    {
        abort(422);
    }
}
