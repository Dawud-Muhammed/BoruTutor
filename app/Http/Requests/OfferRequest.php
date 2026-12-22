<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\LessonPlan;
use App\Queries\ProfileData;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

final class OfferRequest extends ProfileRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        $id = 'required|integer:strict|between:1,9007199254740991';
        $short = ['nullable', 'string', 'max:300', self::SAFE];
        $version = 'required|integer:strict|between:1,2147483646';
        $operations = ['offer', 'invite', 'accept', 'declineInvite', 'cancel', 'shortlist', 'unlist', 'withdraw', 'decline', 'hire'];
        $base = ['revision' => $version, 'operation' => ['required', 'string', Rule::in($operations)]];

        return $base + match ($this->input('operation')) {
            'invite' => ['tutor' => 'required|uuid', 'note' => $short],
            'accept','declineInvite','cancel' => ['invitation' => $id],
            'offer' => [
                'proposal' => 'present|nullable|integer:strict|between:1,9007199254740991',
                'version' => 'required|integer:strict|between:0,2147483646',
                'amount' => ['required', 'string', 'regex:/^(?!0(?:\.0{1,2})?$)(?:0|[1-9][0-9]{0,12})(?:\.[0-9]{1,2})?$/D'],
                'unit' => 'required|string|in:hour,session,week,month',
                'minutes' => LessonPlan::MINUTES_RULE,
                'sessions' => 'required|integer:strict|between:1,32767|gte:frequency',
                'frequency' => 'required|integer:strict|between:1,7',
                'per_person' => 'required|boolean:strict',
                'format' => 'required|string|in:formatOnline,formatInPerson',
                'support' => 'present|array|list|max:5',
                'support.*' => ['string', 'distinct:strict', Rule::in(app(ProfileData::class)->options()['accommodation'])],
                'schedule' => ['required', 'string', 'max:180', self::SAFE],
                'approach' => ['required', 'string', 'max:300', self::SAFE],
                'message' => ['required', 'string', 'max:500', self::SAFE],
                'clarification' => $short,
            ],
            'hire' => ['proposal' => $id, 'version' => $version, 'confirmed' => 'required|boolean:strict|accepted'],
            default => ['proposal' => $id, 'version' => $version],
        };
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->input('operation') !== 'offer') {
                return;
            }
            $sessions = $this->integer('sessions');
            $frequency = $this->integer('frequency');
            if (match ($this->input('unit')) {
                'session' => $sessions !== 1,'week' => $sessions !== $frequency,'month' => $sessions > $frequency * 5,default => false,
            }) {
                $validator->errors()->add('sessions', 'ofCoverage');
            }
        }];
    }

    protected function failedValidation(Validator $validator): never
    {
        $errors = [];
        foreach ($validator->errors()->keys() as $field) {
            $errors[explode('.', $field)[0]] = match (true) {
                isset($validator->failed()[$field]['NotRegex']) => 'vPrivacy',
                $field === 'amount' => 'vRate',
                $field === 'sessions' => 'ofCoverage',
                default => 'vField',
            };
        }
        throw new HttpResponseException(response()->json(['errors' => $errors], 422)->header('Cache-Control', 'private, no-store'));
    }
}
