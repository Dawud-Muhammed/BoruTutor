<?php

declare(strict_types=1);

namespace App\Queries\Work;

use App\Data\Hundredths;
use App\Services\Requests\RequestAvailability;
use Illuminate\Support\Str;
use stdClass;

final class WorkCard
{
    public const FIELDS = ['r.public_id', 'v.title', 'v.brief', 'v.kind', 'v.format', 'v.area', 'v.unit', 'v.amount_santim', 'v.per_person', 'v.learner_count', 'v.days', 'v.starts', 'v.ends', 'v.availability'];

    public const DETAIL = ['r.revision', 'v.objective', 'v.language', 'v.method', 'v.start_date', 'v.duration', 'v.sessions', 'v.frequency', 'v.support'];

    /** @return array<string,mixed> */
    public static function present(stdClass $row): array
    {
        $card = [
            'publicId' => $row->public_id, 'title' => $row->title, 'brief' => isset($row->revision) ? $row->brief : Str::limit($row->brief, 96, '…', preserveWords: true),
            'availability' => RequestAvailability::summary($row),
            'pairs' => json_decode($row->pairs, true, flags: JSON_THROW_ON_ERROR),
            'guardian' => in_array($row->kind, ['linked', 'family'], true),
            'kind' => in_array($row->kind, ['linked', 'self'], true) ? 'individual' : $row->kind,
            'count' => $row->learner_count, 'format' => $row->format, 'area' => $row->area,
            'total' => Hundredths::format($row->amount_santim * ($row->per_person ? $row->learner_count : 1)),
            'each' => $row->per_person ? Hundredths::format($row->amount_santim) : null, 'unit' => $row->unit,
            'proposalCount' => (int) $row->proposal_count, 'saved' => $row->saved ?? false, 'applied' => $row->applied ?? false,
            'customer' => $row->customer ?? false, 'creator' => $row->creator ?? false,
        ];
        if (! isset($row->revision)) {
            return $card;
        }

        return $card + [
            'version' => $row->revision, 'objective' => $row->objective,
            'language' => $row->language, 'method' => $row->method,
            'support' => json_decode($row->support, true, flags: JSON_THROW_ON_ERROR),
            'days' => json_decode($row->days, true, flags: JSON_THROW_ON_ERROR),
            'start' => RequestAvailability::time($row->starts), 'end' => RequestAvailability::time($row->ends), 'date' => $row->start_date,
            'duration' => $row->duration, 'sessions' => $row->sessions, 'frequency' => $row->frequency,
        ];
    }
}
