<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\ServiceAreas;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CompareTutorsRequest extends FormRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'list', 'min:1', 'max:3'],
            'ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
            'area' => ['sometimes', 'string', Rule::in(array_keys(ServiceAreas::POINTS))],
            'radius' => ['required_with:area,lat,lng', 'integer', Rule::in(ServiceAreas::RADII)],
            'lat' => 'required_with:lng|missing_with:area|numeric|between:-90,90',
            'lng' => 'required_with:lat|missing_with:area|numeric|between:-180,180',
        ];
    }
}
