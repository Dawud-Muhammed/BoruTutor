<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Models\Media;
use App\Support\Localization\FieldMessages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

final class PhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->header('X-Photo-Scope') === (string) $this->user()->id
            && $this->user()->can('create', Media::class);
    }

    /** @return array<string,string> */
    public function rules(): array
    {
        $rules = ['revision' => 'required|integer|min:0'];
        if ($this->isMethod('POST')) {
            $rules += [
                'photo' => 'required|file',
                'zoom' => 'sometimes|integer|between:100,400',
                'x' => 'sometimes|integer|between:-100,100',
                'y' => 'sometimes|integer|between:-100,100',
                'rotation' => 'sometimes|integer|in:0,90,180,270',
            ];
        }
        if (array_diff(array_keys($this->all()), array_keys($rules))) {
            throw FieldMessages::failure('photo', 'auth.invalid_request');
        }

        return $rules;
    }

    protected function failedValidation(Validator $validator): never
    {
        $file = $this->file('photo');
        if ($file instanceof UploadedFile && $file->getError() === UPLOAD_ERR_INI_SIZE) {
            abort(413);
        }
        throw FieldMessages::failure('photo', 'photo.photoInvalid');
    }
}
