<?php

declare(strict_types=1);

namespace App\Actions\Discovery;

use App\Actions\Profiles\ProfileLock;
use App\Data\ServiceAreas;
use App\Models\User;
use App\Services\Access\AccessAudit;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\DB;

final readonly class SetServiceArea
{
    public function __construct(private ProfileLock $lock, private AccessAudit $audit) {}

    public function execute(User $actor, int $version, ?string $place, int $radius): void
    {
        DB::transaction(function () use ($actor, $version, $place, $radius): void {
            $profile = $this->lock->forMember($actor, $version);
            if ($place === null) {
                DB::table('tutor_service_areas')->where('user_id', $actor->id)->delete();
            } else {
                if (! isset(ServiceAreas::POINTS[$place]) || ! in_array($radius, ServiceAreas::RADII, true)
                    || ! DB::table('tutor_references')->where('user_id', $actor->id)->where('code', 'formatInPerson')->exists()) {
                    throw FieldMessages::failure('place', 'search.dsLocation');
                }
                [$latitude,$longitude] = ServiceAreas::POINTS[$place];
                DB::statement('INSERT INTO tutor_service_areas (user_id,place,origin,coverage_m) VALUES (?,?,ST_SetSRID(ST_MakePoint(?,?),4326)::geography,?)
                    ON CONFLICT (user_id) DO UPDATE SET place = excluded.place, origin = excluded.origin,
                    coverage_m = excluded.coverage_m, updated_at = now()', [$actor->id, $place, $longitude, $latitude, $radius * 1000]);
            }
            $profile->increment('version');
            $this->audit->record($actor, 'profile.coverage', 'profile', $actor->id, after: ['version' => $profile->version]);
        });
    }
}
