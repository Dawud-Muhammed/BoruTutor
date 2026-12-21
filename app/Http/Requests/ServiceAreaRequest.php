<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\ServiceAreas;
use Illuminate\Validation\Rule;

final class ServiceAreaRequest extends ProfileRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'version' => 'required|integer|min:1',
            'place' => ['present', 'nullable', 'string', Rule::in(array_keys(ServiceAreas::POINTS))],
            'radius' => ['required_with:place', 'nullable', 'integer', Rule::in(ServiceAreas::RADII)],
        ];
    }
}
