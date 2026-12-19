<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

final class ChallengeRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return $this->routeIs('verification.send') ? ['operation_id' => 'required|uuid'] : ['code' => 'required|string|digits:6'];
    }
}
