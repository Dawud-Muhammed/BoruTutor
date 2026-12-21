<?php

declare(strict_types=1);

namespace App\Actions\Translation;

use App\Exceptions\AiFailure;
use App\Models\TranslationSource;
use App\Models\User;
use App\Queries\PublicTutor;
use App\Services\Translation\TutorPassage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class TranslateTutorProfile
{
    public function __construct(private PublicTutor $tutors, private ResolveTranslation $resolve) {}

    /** @return array<string,mixed> */
    public function execute(?User $actor, string $scope, string $publicId, int $version, string $field, string $locale, bool $generate, bool $retry): array
    {
        return DB::transaction(function () use ($actor, $scope, $publicId, $version, $field, $locale, $generate, $retry): array {
            // Match the profile edit lock before registering the passage. The provider runs after commit.
            $row = DB::table('member_profiles')->where('public_id', $publicId)->sharedLock()->first(['version']);
            abort_unless($row !== null, 404);
            $profile = $this->tutors->published($publicId);
            abort_unless($profile !== null, 404);
            abort_unless($row->version === $version && $profile['version'] === $version, 409);
            try {
                $passage = new TutorPassage($profile, $field);
            } catch (AiFailure) {
                abort(422);
            }
            $identity = $passage->identity();
            $source = $generate
                ? TranslationSource::unguarded(static fn () => TranslationSource::query()->firstOrCreate($identity, [
                    'revision' => (string) Str::uuid(), 'original' => $passage->original, 'protected_terms' => $passage->terms,
                    'public' => true, 'published' => true, 'allow_external' => true,
                ]))
                : TranslationSource::query()->where($identity)->first();
            abort_unless($source !== null, 404);
            $result = $this->resolve->execute($source->id, $locale, $actor, $scope, $generate, $retry, revision: $source->revision);

            return ['version' => $version, 'field' => $field] + array_intersect_key($result, array_flip(['status', 'target', 'text', 'retryable', 'provider']));
        });
    }
}
