<?php

declare(strict_types=1);

namespace App\Http\Requests\Profiles;

use App\Models\Media;
use App\Services\Media\EvidenceDocument;
use App\Support\Localization\FieldMessages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

final class EvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->header('X-Profile-Scope') === (string) $this->user()->id
            && $this->user()->can('attachEvidence', Media::class);
    }

    /** @return array<string,string> */
    public function rules(): array
    {
        $rules = ['version' => 'required|integer|min:0|max:2147483647'];
        if ($this->isMethod('POST')) {
            $rules['evidence'] = 'required|file';
        }
        if (array_diff(array_keys($this->all()), array_keys($rules))) {
            throw FieldMessages::failure('evidence', 'auth.invalid_request');
        }

        return $rules;
    }

    protected function failedValidation(Validator $validator): never
    {
        $file = $this->file('evidence');
        abort_if($file instanceof UploadedFile && $file->getError() === UPLOAD_ERR_INI_SIZE, 413);
        throw EvidenceDocument::invalid();
    }
}
