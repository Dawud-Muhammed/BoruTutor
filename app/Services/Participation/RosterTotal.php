<?php

declare(strict_types=1);

namespace App\Services\Participation;

use App\Models\ParticipationRevision;

/** Reconcile an explicit future quote against the exact roster. No default price, charge or ledger entry. */
final readonly class RosterTotal
{
    public function __construct(
        public string $basis,
        public int $unitSantim,
        public int $learners,
        public int $totalSantim,
    ) {}

    public function matches(ParticipationRevision $revision): bool
    {
        if ($this->learners < 1 || $this->unitSantim < 0 || $this->learners !== $revision->members()->count()) {
            return false;
        }

        return match ($this->basis) {
            'flat' => $this->unitSantim === $this->totalSantim,
            'per_learner' => $this->unitSantim <= intdiv(PHP_INT_MAX, $this->learners)
                && $this->unitSantim * $this->learners === $this->totalSantim,
            default => false,
        };
    }
}
