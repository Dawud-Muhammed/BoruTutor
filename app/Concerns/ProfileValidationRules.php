<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

trait ProfileValidationRules
{
    /** @return list<string> */
    protected function nameRules(): array
    {
        return ['bail', 'required', 'string', 'max:255', 'regex:/^(?=.*\p{L})[^\p{C}]+$/uD'];
    }

    /** @return array<string,list<string|Unique>> */
    protected function profileRules(int $userId): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => ['bail', 'present', 'nullable', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($userId)],
        ];
    }
}
