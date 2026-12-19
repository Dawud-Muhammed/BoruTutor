<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Support\MobileNumber;
use Illuminate\Foundation\Http\FormRequest;

final class MobileRequest extends FormRequest
{
    use PasswordValidationRules,ProfileValidationRules;

    public function authorize(): bool
    {
        return $this->routeIs('mobile.store')
            ? $this->user()?->can('manage', $this->user()) === true
            : $this->user() === null;
    }

    protected function prepareForValidation(): void
    {
        $mobile = $this->input('mobile');
        if (is_string($mobile)) {
            $this->merge(['mobile' => MobileNumber::normalize($mobile)]);
        }
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'mobile' => ['required', 'string'],
            'operation_id' => ['required', 'uuid'],
            ...match ($this->route()->getName()) {
                'register.store' => [
                    'name' => $this->nameRules(),
                    'password' => $this->passwordRules(),
                    'google_ticket' => ['sometimes', 'required', 'string', 'uuid'],
                ],
                'mobile.store' => ['current_password' => $this->currentPasswordRules()],
                'password.recover' => [],
                'legacy.store' => [
                    'email' => ['required', 'string', 'max:255', 'email'],
                    'password' => ['required', 'string', 'max:1024'],
                    'code' => ['nullable', 'string', 'digits:6', 'prohibits:recovery_code'],
                    'recovery_code' => ['nullable', 'string', 'max:100'],
                ],
                default => throw new \LogicException('Unknown mobile operation'),
            },
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return [
            'mobile.required' => __('auth.mobile'),
            'google_ticket.*' => __('google.expired'),
        ];
    }
}
