<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Support\MobileNumber;
use Laravel\Fortify\Http\Requests\LoginRequest;

final class MobileLoginRequest extends LoginRequest
{
    protected function prepareForValidation(): void
    {
        $mobile = $this->input('mobile');
        $this->merge(['mobile' => is_string($mobile) ? MobileNumber::normalize($mobile) : null]);
    }

    /** @return array<string,string> */
    public function rules(): array
    {
        return ['mobile' => 'required|string', 'password' => 'required|string|max:1024', 'remember' => 'sometimes|in:1,0,on,off,true,false'];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return ['mobile.required' => __('auth.mobile')];
    }
}
