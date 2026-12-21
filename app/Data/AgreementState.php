<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\TutoringRequest;
use stdClass;

/** State observed under this hire's transaction lock. */
final readonly class AgreementState
{
    public function __construct(
        public TutoringRequest $request,
        public string $side,
        public stdClass $offer,
        public stdClass $requirements,
        public ?stdClass $latest,
        public ?stdClass $active,
        public ?stdClass $consent,
        public int $consentVersion,
        public bool $voluntary,
    ) {}

    public function other(): int
    {
        return $this->side === 'customer' ? $this->offer->tutor_id : $this->request->customer_id;
    }
}
