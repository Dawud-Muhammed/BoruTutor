<?php

declare(strict_types=1);

namespace App\Actions\Tutoring;

use App\Models\User;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\DB;

final readonly class PublishAgreementConditions
{
    public function __construct(private Authority $authority, private AccessAudit $audit) {}

    public function execute(User $actor, int $version, string $terms): void
    {
        $this->authority->admin($actor, function (User $owner) use ($version, $terms): void {
            $latest = DB::table('agreement_conditions')->orderByDesc('version')->first();
            if (($latest->version ?? 0) !== $version || $latest?->terms === $terms) {
                throw FieldMessages::failure('version', 'commercial.comStale');
            }
            DB::table('agreement_conditions')->insert([
                'version' => $version + 1, 'terms' => $terms,
                'published_by' => $owner->id, 'publisher_category' => $owner->category->value,
            ]);
            $this->audit->record($owner, 'conditions.published', 'conditions', $version + 1,
                ['version' => $version], ['version' => $version + 1]);
        });
    }
}
