<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

final class StaffInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() === null;
    }

    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'mobile' => 'required|string|max:32',
            'code' => 'required|string|max:64',
            'password' => 'required|string',
            'password_confirmation' => 'required|string',
        ];
    }
}
