<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\StudyGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StudyGroup */
final class StudyGroupResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        // These are shared learning preferences, never personal support settings.
        return [
            'name' => $this->name, 'objective' => $this->objective, 'subject' => $this->subject,
            'grade' => $this->grade, 'language' => $this->language, 'format' => $this->format,
            'area' => $this->area, 'accommodation' => $this->accommodation,
        ];
    }
}
