<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Concerns\PasswordValidationRules;
use Illuminate\Foundation\Http\FormRequest;

final class ResetPasswordRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        return $this->session()->has('reset_grant') && ! $this->user();
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return ['password' => $this->passwordRules(), 'recovery_code' => ['nullable', 'string', 'max:100']];
    }
}
