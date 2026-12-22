<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\LessonPlan;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

final class BookingRequest extends ProfileRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        $version = 'required|integer:strict|between:1,2147483646';
        $index = 'integer:strict|between:0,'.(LessonPlan::MAX_LESSONS - 1);
        $reason = ['string', 'max:500', self::SAFE];
        $confirm = 'required|boolean:strict|accepted';

        return match ($this->route()?->getName()) {
            'bookings.listing' => ['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from', 'page' => 'integer:strict|between:1,10000', 'status' => 'nullable|string|in:pending,confirmed,voluntary,reserved,review,cancelled,expired,replaced', 'format' => 'nullable|string|in:formatInPerson,formatOnline'],
            'bookings.reserve' => ['revision' => $version, 'confirmed' => $confirm, 'operationId' => 'required|uuid',
                'units' => 'required|array|list|min:1|max:'.LessonPlan::MAX_LESSONS, 'units.*' => 'distinct:strict|'.$index,
                'renewals' => 'array|max:'.LessonPlan::MAX_LESSONS, 'renewals.*' => 'required|uuid'],
            'bookings.store' => ['version' => $version, 'operation' => 'required|string|in:propose,accept,decline,withdraw,cancel'] + match ($this->input('operation')) {
                'propose' => ['session' => 'required|'.$index, 'date' => 'required|date_format:Y-m-d', 'time' => 'required|date_format:H:i', 'reason' => ['nullable', ...$reason]],
                'cancel' => ['session' => 'nullable|'.$index, 'reason' => ['required', ...$reason], 'confirmed' => $confirm],
                default => ['change' => 'required|uuid'],
            },
            default => [],
        };
    }

    protected function failedValidation(Validator $validator): never
    {
        $errors = [];
        foreach ($validator->errors()->keys() as $field) {
            $errors[$field] = $field === 'reason' ? 'vPrivacy' : 'vField';
        }
        throw new HttpResponseException(response()->json(['errors' => $errors], 422)->header('Cache-Control', 'private, no-store'));
    }
}
