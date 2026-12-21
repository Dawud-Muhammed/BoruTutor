<?php

declare(strict_types=1);

namespace App\Actions\Tutoring;

use App\Models\User;
use App\Policies\PayoutDestinationPolicy;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Support\Localization\FieldMessages;
use App\Support\MobileNumber;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final readonly class RegisterTutorPayoutDestination
{
    public function __construct(private Authority $authority, private PayoutDestinationPolicy $policy, private AccessAudit $audit) {}

    public function execute(User $actor, int $version, #[SensitiveParameter] ?string $phone): void
    {
        $canonical = $phone === null ? null : MobileNumber::normalize($phone);
        if ($phone !== null && ! str_starts_with($canonical ?? '', '+2517')) {
            throw FieldMessages::failure('phone', 'commercial.comInvalidPhone');
        }

        $this->authority->reviewTransaction(function () use ($actor, $version, $canonical): void {
            $tutor = $actor->lockForAccountChange();
            abort_unless($this->policy->manage($tutor), 403);
            $previous = DB::table('tutor_payout_destinations')->where('tutor_id', $tutor->id)
                ->orderByDesc('version')->first(['version', 'encrypted_phone']);
            if (($previous->version ?? 0) !== $version || ($canonical === null && ! $previous?->encrypted_phone)) {
                throw FieldMessages::failure('version', 'commercial.comStale');
            }
            // Withdrawing a number appends an unavailable version. Earlier
            // agreements keep their exact recipient reference.
            DB::table('tutor_payout_destinations')->insert([
                'tutor_id' => $tutor->id, 'tutor_category' => $tutor->category->value, 'version' => $version + 1,
                'encrypted_phone' => $canonical === null ? null : Crypt::encryptString($canonical),
            ]);
            $this->audit->record($tutor, $canonical === null ? 'destination.withdrawn' : 'destination.registered',
                'marketplace', $tutor->id, ['version' => $version], ['version' => $version + 1]);
        });
    }
}
