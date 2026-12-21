<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\ServiceAreas;
use App\Queries\Discovery\SubjectTerms;
use App\Queries\ProfileData;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

final class WorkSearchRequest extends FormRequest
{
    /** @var array<string,list<string>> */
    public array $choices;

    /** @var list<string> */
    public array $places;

    /** @return array<string,mixed> */
    public function validationData(): array
    {
        $filters = array_filter($this->query(), static fn ($value) => $value !== null && $value !== '');
        if (isset($filters['q']) && is_string($filters['q'])) {
            $filters['q'] = SubjectTerms::clean($filters['q']);
        }
        foreach (['posted', 'unit', 'kind', 'format'] as $name) {
            if (isset($filters[$name]) && is_string($filters[$name])) {
                $filters[$name] = [$filters[$name]];
            }
        }

        return $filters;
    }

    /** @return array<string,mixed> */
    public function rules(ProfileData $data): array
    {
        $options = $data->options();
        $choices = $this->choices = Arr::only($options, ['subject', 'grade', 'teaching_language', 'format']);
        $this->places = in_array('areaBahirDar', $options['area'], true) && in_array('formatInPerson', $choices['format'], true)
            ? array_keys(ServiceAreas::POINTS) : [];
        $rules = [
            'q' => ['bail', 'string', 'max:100', 'not_regex:~[<>\p{Cc}\p{Cf}@]|(?:\p{Nd}[\s().+-]*){8}|\d{1,3}\.\d+\s*[,; ]\s*[+-]?\d{1,3}\.\d+~u'],
            'subject' => ['bail', 'string', 'prohibits:q', Rule::in($choices['subject'])],
            'grade' => ['bail', 'string', Rule::in($choices['grade'])],
            'language' => ['bail', 'string', Rule::in($choices['teaching_language'])],
            'area' => ['bail', 'string', Rule::in($this->places)],
            'sort' => 'bail|string|in:newest,oldest',
            'page' => 'integer|between:1,10000',
        ];
        foreach (['format' => $choices['format'], 'posted' => ['student', 'guardian'],
            'kind' => ['individual', 'family', 'group'], 'unit' => ['hour', 'session', 'week', 'month']] as $name => $allowed) {
            $rules[$name] = ['array', 'list', 'max:'.count($allowed)];
            $rules[$name.'.*'] = ['bail', 'string', 'distinct:strict', Rule::in($allowed)];
        }

        return $rules;
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [static function (\Illuminate\Validation\Validator $validator): void {
            if (array_diff_key($validator->getData(), $validator->getRules())) {
                $validator->errors()->add('form', 'dsInvalid');
            }
        }];
    }

    protected function failedValidation(Validator $validator): void
    {
        // Never echo arbitrary query keys or flash user-entered keywords.
        $this->server->set('QUERY_STRING', '');
        throw new HttpResponseException($this->expectsJson()
            ? response()->json(['error' => 'dsInvalid'], 422)->header('Cache-Control', 'private, no-store')
            : to_route('site.work')->with('workIssue', 'dsInvalid'));
    }
}
