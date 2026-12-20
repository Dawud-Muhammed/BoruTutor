<?php

declare(strict_types=1);

namespace App\Http\Requests\Access;

use App\Enums\AccountCategory;
use App\Support\Localization\FieldMessages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

final class AccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user?->privilegedReady() && $user->category === ($this->routeIs('owner.*') ? AccountCategory::Owner : AccountCategory::Staff);
    }

    /** @return array<string,string> */
    public function rules(): array
    {
        $id = 'integer|min:1|max:2147483647';
        $version = 'integer|min:0|max:2147483647';
        if ($this->isMethodSafe()) {
            return ['q' => 'nullable|string|max:80', 'page' => 'sometimes|integer|min:1|max:100000',
                'status' => 'nullable|in:active,enrolling,pending,cancelled,suspended',
                'outcome' => 'nullable|in:success,denied,failed', 'queue' => 'nullable|'.$id];
        }
        if ($this->routeIs('staff.check')) {
            return [];
        }
        $base = ['reason' => 'required|in:team,coverage,security,correction,other'];
        if (! $this->routeIs('owner.invite', 'owner.create')) {
            $base['version'] = 'required|'.$version;
        }
        $name = 'required|string|max:80';
        $selection = ['role_id' => ($this->routeIs('owner.invite') ? 'nullable|required_with:queue_id,record_id,role_version|' : 'required|').$id,
            'role_version' => 'nullable|required_with:role_id|'.$version, 'queue_id' => 'nullable|prohibits:record_id|'.$id,
            'record_id' => 'nullable|prohibits:queue_id|'.$id];

        return $base + match ($this->route()->getName()) {
            'owner.invite' => ['name' => $name, 'mobile' => 'required|string|max:32'] + $selection,
            'owner.assign' => $selection,
            'owner.revoke' => ['grant_id' => 'required|'.$id],
            'owner.status' => ['operation' => 'required|in:suspend,reactivate,resend,cancel'],
            'owner.create','owner.update' => ['name' => $name, 'description' => 'required|string|max:500', 'abilities' => 'present|array|list|max:20',
                'abilities.*' => 'required|string|distinct:strict|max:60'],
            'owner.archive' => ['archive' => 'required|boolean'],
            'owner.reassign' => ['staff_id' => 'present|nullable|'.$id],
            default => abort(403),
        };
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach ($this->only('version', 'role_version', 'queue_id', 'record_id', 'grant_id', 'role_id', 'staff_id', 'queue', 'page') as $field => $value) {
                if ($value !== null && ! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
                    $validator->errors()->add($field, __('auth.invalid_request'));
                }
            }
            if (! $this->isMethodSafe() && array_diff_key($this->except('_token'), $this->rules())) {
                $validator->errors()->add('form', __('auth.invalid_request'));
            }
        });
    }

    protected function failedValidation(Validator $validator): never
    {
        abort_if($this->isMethodSafe(), 422);
        // The access form emits a single curated error, including its language variants.
        request()->attributes->remove('field_messages');
        $field = explode('.', $validator->errors()->keys()[0])[0];
        throw FieldMessages::failure($field, match ($field) {
            'mobile' => 'mobile.invalid',
            'record_id','queue_id','role_id','abilities' => 'governance.invalidScope',
            'version','role_version' => 'governance.stale',
            default => 'governance.invalidField',
        });
    }

    public function optionalId(string $field): ?int
    {
        return $this->filled($field) ? $this->integer($field) : null;
    }
}
