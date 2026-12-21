<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

final class StudyGroupRequest extends FormRequest
{
    // Member-written text remains private. Exclude markup, control characters,
    // contact information and precise coordinates from the shared fields.
    private const TEXT = 'not_regex:~[<>@\x00-\x08\x0B\x0C\x0E-\x1F]|\p{Cf}|https?://|www\.|(?:\p{N}[\s().+-]*){9,}|[+-]?\d{1,3}\.\d{3,}\s*[,; ]\s*[+-]?\d{1,3}\.\d{3,}~iu';

    public function authorize(): bool
    {
        return $this->user() !== null && Participation::member($this->user());
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        $confirmed = ['confirmed' => 'required|boolean:strict|accepted'];

        return match ($this->route()?->getName()) {
            'groups.store' => $confirmed + [
                'name' => ['required', 'string', 'min:2', 'max:80', 'regex:/[\p{L}\p{N}]/u', self::TEXT],
                'objective' => ['required', 'string', 'min:10', 'max:300', 'regex:/\p{L}/u', self::TEXT],
                'subject' => 'required|string|max:48', 'grade' => 'required|string|max:48',
                'format' => 'required|string|max:48', 'language' => 'required|string|max:48',
                'area' => 'nullable|string|max:48|required_if:format,formatInPerson',
                'accommodation' => 'nullable|string|max:48',
            ],
            'groups.invite' => ['mobile' => 'required|string|max:24'],
            'groups.decision' => $confirmed + ['operation' => 'required|string|in:accept,decline,cancel'],
            'groups.members' => $confirmed + [
                'operation' => 'required|string|in:remove,leave,archive',
                'membership_id' => 'required_if:operation,remove|prohibited_unless:operation,remove|integer:strict|min:1',
                'version' => 'required|integer:strict|min:1|max:2147483646',
            ],
            'groups.concerns' => $confirmed + [
                'membership_id' => 'required|integer:strict|min:1',
                'issue' => 'required|string|in:privacy,safety,access,other',
                'submission' => 'required|string|uuid',
                'description' => ['required', 'string', 'min:10', 'max:1200', 'regex:/\p{L}/u', self::TEXT],
            ],
            default => [],
        };
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff_key($this->except('_token'), $this->rules()) !== []) {
                $validator->errors()->add('form', 'invalid');
            }
        }];
    }

    protected function failedValidation(Validator $validator): never
    {
        request()->attributes->remove('field_messages');
        $errors = [];
        foreach ($validator->errors()->keys() as $field) {
            $target = in_array($field, ['version', 'operation', 'membership_id', 'confirmed', 'submission'], true) ? 'form' : $field;
            $message = match ($field) {
                'name' => 'sgNameError',
                'objective','description' => 'sgTextError',
                'version' => 'sgStale',
                default => 'sgInvalid',
            };
            $errors[$target] = FieldMessages::text($target, 'groups.'.$message);
        }
        throw ValidationException::withMessages($errors);
    }
}
