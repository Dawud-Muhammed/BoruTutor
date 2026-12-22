<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\Hundredths;
use App\Data\ServiceAreas;
use App\Queries\Discovery\SubjectTerms;
use App\Queries\ProfileData;
use App\Support\Localization\Languages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

final class TutorSearchRequest extends FormRequest
{
    private ?string $issue = null;

    /** @return array<string,mixed> */
    public function validationData(): array
    {
        $data = array_filter($this->except('_token'), static fn ($value) => $value !== null && $value !== '');
        if (isset($data['q']) && is_string($data['q'])) {
            $data['q'] = SubjectTerms::clean($data['q']);
        }
        foreach (['min', 'max'] as $field) {
            if (isset($data[$field]) && is_int($data[$field])) {
                $data[$field] = (string) $data[$field];
            }
        }

        return $data;
    }

    /** @return array<string,mixed> */
    public function rules(ProfileData $profiles): array
    {
        $active = $profiles->options();
        $choice = static fn (string $group) => ['bail', 'string', Rule::in($active[$group])];
        $money = ['bail', 'string', 'regex:/^(0|[1-9][0-9]{0,12})(\.[0-9]{1,2})?$/D'];
        $transient = $this->isMethod('POST') ? 'sometimes' : 'missing';

        return [
            'q' => ['bail', 'string', 'max:100', 'not_regex:~[<>\p{Cc}\p{Cf}]|[+-]?\d{1,3}\.\d{3,}\s*[,; ]\s*[+-]?\d{1,3}\.\d{3,}~u'],
            'subject' => $choice('subject'), 'grade' => $choice('grade'),
            'language' => $choice('teaching_language'), 'method' => $choice('method'), 'format' => $choice('format'),
            'support' => [$transient, 'array', 'list', 'max:5'],
            'support.*' => [...$choice('accommodation'), 'distinct:strict'],
            'unit' => 'bail|string|in:hour,session,week,month', 'min' => $money, 'max' => $money,
            'date' => ['bail', 'string', 'date_format:Y-m-d', 'missing_with:day', 'after_or_equal:'.now(Languages::ZONE)->toDateString()],
            'day' => 'integer|between:1,7', 'start' => 'required_with:end,date|date_format:H:i', 'end' => 'required_with:date|date_format:H:i',
            'volunteer' => 'boolean', 'sort' => 'bail|string|in:relevant,nearest,low,high',
            'area' => ['bail', 'string', Rule::in(array_keys(ServiceAreas::POINTS))],
            'radius' => 'integer|in:1,3,5,10,20', 'page' => 'integer|between:1,10000',
            'lat' => [$transient, 'numeric', 'between:-90,90'],
            'lng' => [$transient, 'numeric', 'between:-180,180'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $data = $validator->getData();
            if (array_diff_key($data, $validator->getRules()) || ($this->isMethod('POST') && $this->query->count())) {
                $validator->errors()->add('form', 'dsInvalid');
            }
            $sort = $data['sort'] ?? 'relevant';
            if (! isset($data['unit']) && (isset($data['min']) || isset($data['max']) || in_array($sort, ['low', 'high'], true))) {
                $validator->errors()->add('unit', 'dsUnit');
            }
            if (isset($data['min'], $data['max']) && Hundredths::parse($data['min']) > Hundredths::parse($data['max'])) {
                $validator->errors()->add('max', 'dsRange');
            }
            if (isset($data['date']) && now(Languages::ZONE)->format('Y-m-d H:i') >= $data['date'].' '.$data['start']) {
                $validator->errors()->add('date', 'dsDate');
            }
            if (isset($data['start'], $data['end']) && $data['end'] <= $data['start']) {
                $validator->errors()->add('end', 'dsTime');
            }
            if (isset($data['lat']) !== isset($data['lng']) || isset($data['lat'], $data['area'])) {
                $validator->errors()->add('lat', 'dsLocation');
            }
            if ($sort === 'nearest' && ((! isset($data['lat']) && ! isset($data['area'])) || ($data['format'] ?? null) === 'formatOnline')) {
                $validator->errors()->add('sort', 'dsNearest');
            }
        }];
    }

    /** Never flash device coordinates or private accommodations into a session. */
    protected function failedValidation(Validator $validator): void
    {
        $errors = [];
        foreach ($validator->errors()->keys() as $field) {
            $field = explode('.', $field)[0];
            $errors[$field] = [match ($field) {
                'q' => 'dsKeyword',
                'lat','lng','area','radius' => 'dsLocation',
                'date' => 'dsDate',
                'start','end','day' => $this->filled('date') ? 'dsDate' : 'dsTime',
                'unit' => 'dsUnit',
                'min','max' => 'dsRange',
                'sort' => $this->input('sort') === 'nearest' ? 'dsNearest' : 'dsInvalid',
                default => 'dsInvalid',
            }];
        }
        $this->issue = array_values($errors)[0][0];
        if ($this->isMethod('POST') || $this->expectsJson()) {
            throw new HttpResponseException(response()->json(['error' => $this->issue, 'errors' => $errors], 422)
                ->header('Cache-Control', 'private, no-store'));
        }
    }

    public function error(): ?string
    {
        return $this->issue;
    }

    /** @return array<string,mixed> */
    public function filters(): array
    {
        if ($this->issue !== null) {
            return [];
        }
        $filters = $this->validated();
        foreach (['radius', 'page', 'day'] as $field) {
            if (isset($filters[$field])) {
                $filters[$field] = (int) $filters[$field];
            }
        }
        if (isset($filters['volunteer'])) {
            $filters['volunteer'] = (bool) $filters['volunteer'];
        }

        return $filters;
    }
}
