<?php

declare(strict_types=1);

namespace App\Actions\Translation;

use App\Exceptions\AiFailure;
use App\Models\PublicContentRevision;
use App\Models\User;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Services\Ai\AiSafety;
use App\Services\Translation\PublishedPassage;

final readonly class SuggestSiteTranslation
{
    public function __construct(private Authority $authority, private ResolveTranslation $resolve, private AccessAudit $audit) {}

    /** @return array<string,string|int|bool|null> */
    public function execute(User $actor, string $scope, string $field, string $target, ?int $edition, bool $retry): array
    {
        $action = function (User $owner) use ($scope, $field, $target, $edition, $retry): array {
            $passage = new PublishedPassage($owner, $field);
            abort_if(! $passage->edition || ($edition !== null && $edition !== $passage->edition), 409);
            try {
                AiSafety::check($passage->original);
            } catch (AiFailure) {
                abort(422);
            }
            $source = $passage->source($edition !== null);
            if ($edition !== null) {
                $release = PublicContentRevision::query()->where('locale', 'en')->where('version', $edition)
                    ->whereNotNull('published_at')->sole(['id']);
                $this->audit->record($owner, 'content.suggestion', 'content', $release->id, after: ['version' => $edition]);
            }
            $initial = ['edition' => $passage->edition, 'original' => $passage->original, 'language' => 'en', 'target' => $target];

            return $initial + ($source
                ? $this->resolve->execute($source->id, $target, $owner, $scope, $edition !== null, $retry, revision: $source->revision)
                : ['status' => 'original']);
        };

        return $edition !== null ? $this->authority->admin($actor, $action) : $action($this->authority->owner($actor));
    }
}
