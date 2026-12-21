<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Queries\ProfileData;
use Illuminate\Validation\Rule;

final class TutorRequest extends ProfileRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        $short = ['required', 'string', 'max:120', self::SAFE];
        $date = ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now('Africa/Addis_Ababa')->toDateString()];
        $clock = ['required', 'string', 'date_format:H:i'];
        $rules = [
            'headline' => ['present', 'nullable', 'string', 'min:5', 'max:140', self::SAFE],
            'biography' => ['present', 'nullable', 'string', 'min:20', 'max:1800', self::SAFE],
            'rate' => ['present', 'required_with:unit', 'nullable', 'string', 'regex:/^(?!0(?:\.0{1,2})?$)(?:0|[1-9][0-9]{0,12})(?:\.[0-9]{1,2})?$/D'],
            'unit' => ['present', 'required_with:rate', 'nullable', 'string', Rule::in(['session', 'hour', 'week', 'month'])],
            'timezone' => 'required|string|timezone:all',
            'qualifications' => 'present|array|list|max:8',
            'qualifications.*' => 'required|array:id,title,institution,field,completed_on',
            'qualifications.*.id' => 'nullable|integer:strict|distinct:strict|min:1',
            'qualifications.*.title' => $short,
            'qualifications.*.institution' => $short,
            'qualifications.*.field' => ['nullable', 'string', 'max:120', self::SAFE],
            'qualifications.*.completed_on' => $date,
            'experience' => 'present|array|list|max:8',
            'experience.*' => 'required|array:title,description,starts_on,ends_on',
            'experience.*.title' => $short,
            'experience.*.description' => ['nullable', 'string', 'max:800', self::SAFE],
            'experience.*.starts_on' => ['required_with:experience.*.ends_on', ...$date],
            'experience.*.ends_on' => [...$date, 'after_or_equal:experience.*.starts_on'],
            'pairs' => 'present|array|list|max:28',
            'pairs.*' => 'required|array:subject,grade',
            'pairs.*.subject' => 'required|string',
            'pairs.*.grade' => 'required|string',
            'availability' => 'present|array|list|max:42',
            'availability.*' => 'required|array:day,start,end,format',
            'availability.*.day' => 'required|integer|min:1|max:7',
            'availability.*.start' => $clock,
            'availability.*.end' => $clock,
            'availability.*.format' => 'required|string',
        ];
        foreach (ProfileData::GROUPS as $key) {
            $rules[$key] = 'present|array|list|max:12';
            $rules[$key.'.*'] = 'required|string|distinct:strict';
        }

        return parent::rules() + $rules;
    }
}
