<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Models\BrandingRevision;
use App\Models\PublicContentRevision;
use App\Models\User;
use App\Services\Access\Authority;
use App\Support\Localization\FieldMessages;
use App\Support\Localization\Languages;
use Illuminate\Support\Facades\DB;

final readonly class PublishContentRelease
{
    public function __construct(private Authority $authority, private ManagePublicContent $content, private ManageBranding $branding) {}

    /** @param array<string,int> $versions */
    public function execute(User $actor, array $versions, int $englishVersion, ?int $brandingVersion, string $reason, ?int $undo = null): void
    {
        $this->authority->admin($actor, function (User $owner) use ($versions, $englishVersion, $brandingVersion, $reason, $undo): void {
            $this->content->latest('en', $englishVersion);
            $previous = PublicContentRevision::query()->selectRaw('DISTINCT ON (locale) locale, id')
                ->whereIn('locale', array_keys($versions))->whereNotNull('published_at')->orderBy('locale')->orderByDesc('version')->pluck('id', 'locale')->all();
            $brandId = $brandingVersion === null ? null : (BrandingRevision::whereNotNull('published_at')->orderByDesc('version')->value('id') ?? 0);
            if (! $versions || count($previous) !== count($versions) || array_diff_key($versions, Languages::SUPPORTED)) {
                throw FieldMessages::failure('form', 'publishing.contentIncomplete');
            }
            $restore = $undo !== null ? $this->restoreSources($undo, $previous, $brandId) : null;
            $published = [];
            // English first. A later failed language, media check or audit rolls back the entire group.
            foreach (array_keys(Languages::SUPPORTED) as $locale) {
                if (! isset($versions[$locale])) {
                    continue;
                }
                $version = $versions[$locale];
                $row = $restore
                    ? $this->content->restore($owner, $locale, $version, $restore['content'][$locale], $reason, true)
                    : $this->content->publish($owner, $locale, $version, $reason);
                $published[$locale] = $row->id;
            }
            $brand = null;
            if ($brandingVersion !== null) {
                $brand = $restore ? $this->branding->restore($owner, $brandingVersion, (int) $restore['brand'], $reason) : $this->branding->publish($owner, $brandingVersion, $reason);
            }
            DB::table('content_releases')->insert([
                'publisher_id' => $owner->id, 'created_at' => now(), 'reverses' => $undo,
                'previous' => json_encode($previous, JSON_THROW_ON_ERROR), 'published' => json_encode($published, JSON_THROW_ON_ERROR),
                'previous_brand' => $brandId, 'published_brand' => $brand?->id,
            ]);
        });
    }

    /**
     * Only reverse the exact group that is still live. Ignore unrelated languages and independently managed branding.
     *
     * @param  array<string,int>  $active
     * @return array{content:array<string,int>,brand:?int}
     */
    private function restoreSources(int $id, array $active, ?int $brand): array
    {
        $release = DB::table('content_releases')->lockForUpdate()->where('id', $id)->first();
        if (! $release || $release->published_brand !== $brand || DB::table('content_releases')->where('reverses', $id)->exists()) {
            throw FieldMessages::failure('version', 'publishing.contentStale');
        }
        $expected = json_decode($release->published, true, flags: JSON_THROW_ON_ERROR);
        ksort($expected);
        ksort($active);
        if ($expected !== $active) {
            throw FieldMessages::failure('version', 'publishing.contentStale');
        }

        return ['content' => json_decode($release->previous, true, flags: JSON_THROW_ON_ERROR), 'brand' => $release->previous_brand];
    }
}
