<?php

declare(strict_types=1);

namespace App\Services\Requests;

use App\Data\Hundredths;
use App\Data\LessonPlan;
use App\Data\ServiceAreas;
use App\Queries\ProfileData;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class RequestTerms
{
    public function __construct(private ProfileData $profiles) {}

    /** Validate both incomplete drafts and a complete revision loaded again at publication.
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function validate(array $input, bool $complete): array
    {
        $data = $input + array_fill_keys(['source', 'source_version', 'target', 'subject', 'grade', 'area', 'private_support', 'title', 'brief', 'objective', 'amount'], null);
        $active = $this->profiles->options(true);
        $single = in_array($data['kind'] ?? '', ['self', 'linked'], true);
        $required = $complete ? 'required' : 'nullable';
        $rules = [
            'operation_id' => 'required|uuid', 'kind' => 'required|string|in:self,linked,family,group',
            'source' => ($data['kind'] ?? null) === 'self' ? 'prohibited' : 'required|integer:strict|between:1,9007199254740991',
            'source_version' => $single ? 'prohibited' : 'required|integer:strict|between:1,2147483647',
            'target' => 'nullable|uuid',
            'subject' => $single ? ['required', 'string', Rule::in($active['subject'])] : 'prohibited',
            'grade' => $single ? ['required', 'string', Rule::in($active['grade'])] : 'prohibited',
            'title' => $required.'|string|max:100', 'brief' => $required.'|string|max:600', 'objective' => $required.'|string|max:400',
            'language' => ['required', 'string', Rule::in($active['teaching_language'])],
            'format' => ['required', 'string', Rule::in($active['format'])],
            'method' => ['required', 'string', Rule::in($active['method'])],
            'area' => ($data['format'] ?? null) === 'formatInPerson' ? ['required', 'string', Rule::in(array_keys(ServiceAreas::POINTS))] : 'prohibited',
            'availability' => 'sometimes|required|array:flexible,times',
            'start' => 'required|string|date_format:H:i', 'end' => 'required|string|date_format:H:i',
            'days' => 'required|array|list|between:1,7', 'days.*' => 'required|integer:strict|between:1,7|distinct:strict',
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Africa/Addis_Ababa')->toDateString()],
            'calendar' => 'required|string|in:gregorian,ethiopian', 'duration' => LessonPlan::MINUTES_RULE,
            'frequency' => 'required|integer:strict|between:1,7', 'sessions' => 'required|integer:strict|between:1,32767',
            'amount' => [$required, 'string', 'regex:/^(0|[1-9][0-9]{0,12})(\.[0-9]{1,2})?$/D'],
            'unit' => 'required|string|in:hour,session,week,month', 'per_person' => 'required|boolean:strict',
            'support' => 'present|array|list|max:5', 'support.*' => ['required', 'string', 'distinct:strict', Rule::in($active['accommodation'])],
            'private_support' => 'nullable|string|max:500',
        ];
        $validator = Validator::make($data, $rules);
        $issues = [];
        foreach ($validator->errors()->keys() as $field) {
            $issues[explode('.', $field)[0]] = 'rqInvalid';
        }
        if (array_diff_key($data, $rules) || array_key_exists('days.*', $input) || array_key_exists('support.*', $input)) {
            $issues['form'] = 'rqInvalid';
        }
        foreach (['source', 'source_version', 'area', 'subject', 'grade'] as $field) {
            if ($rules[$field] === 'prohibited' && $data[$field] !== null) {
                $issues[$field] = 'rqInvalid';
            }
        }
        if ($single && ($data['per_person'] ?? false)) {
            $issues['per_person'] = 'rqInvalid';
        }
        if (! isset($issues['amount']) && $data['amount'] !== null && Hundredths::parse($data['amount']) < 1) {
            $issues['amount'] = 'rqInvalid';
        }
        if (! array_intersect(array_keys($issues), ['start', 'end', 'duration'])
            && self::minutes($data['start']) + $data['duration'] > self::minutes($data['end'])) {
            $issues['end'] = 'rqInterval';
        }
        if (! array_intersect(array_keys($issues), ['days', 'frequency', 'sessions', 'unit'])) {
            $frequency = $data['frequency'];
            if ($frequency > count($data['days']) || $data['sessions'] < $frequency || match ($data['unit']) {
                'session' => $data['sessions'] !== 1,
                'week' => $data['sessions'] !== $frequency,
                'month' => $data['sessions'] > 5 * $frequency,
                default => false,
            }) {
                $issues['sessions'] = 'rqCoverage';
            }
        }
        if (! $issues && isset($data['availability']) && ($error = RequestAvailability::error($data))) {
            $issues['availability'] = $error;
        }
        foreach (['title', 'brief', 'objective'] as $field) {
            if (isset($issues[$field]) || $data[$field] === null) {
                continue;
            }
            if (trim($data[$field]) === '') {
                $issues[$field] = 'rqInvalid';
            }
            if (self::sensitive($data[$field])) {
                $issues[$field] = 'rqPrivacy';
            }
        }
        if ($issues) {
            throw ValidationException::withMessages($issues);
        }

        return $data;
    }

    public static function sensitive(string $text): bool
    {
        $text = str_replace(["\r", "\n", "\t"], ' ', $text);
        $plain = class_exists(\Normalizer::class) ? \Normalizer::normalize($text, \Normalizer::FORM_KC) ?: $text : $text;

        return (bool) preg_match('~[<>@\p{Cc}\p{Cf}]|(?:\p{N}[\s().+-]*){8}|[+-]?\d{1,3}\.\d{3,}\s*[,; ]\s*[+-]?\d{1,3}\.\d{3,}|(?:https?://|www\.|t\.me/|meet\.google|wa\.me|zoom\.us)|\b(?:my name is|named|school|house no|house number|street|home address|diagnos\w*|adhd|autism|diabetes|epilepsy|medical condition|whatsapp|telegram)\b|ትምህርት ቤት|የቤት ቁጥር|ስሜ|የስልክ|ቴሌግራም~iu', $plain);
    }

    public static function minutes(string $value): int
    {
        return (int) substr($value, 0, 2) * 60 + (int) substr($value, 3);
    }
}
