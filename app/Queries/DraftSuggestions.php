<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\ContentTranslation;
use App\Models\PublicContentRevision;
use App\Models\TranslationSource;
use App\Models\User;
use App\Services\Access\Authority;
use App\Services\Translation\DraftPassage;
use App\Support\Localization\FieldMessages;

final readonly class DraftSuggestions
{
    public function __construct(private Authority $authority) {}

    /** @return array<string,PublicContentRevision> */
    public static function pages(): array
    {
        return PublicContentRevision::query()->distinct('locale')->orderBy('locale')->orderByDesc('version')
            ->get()->keyBy('locale')->all();
    }

    /** @return array<string,array<string,array{id:string,status:string,text:?string,failure:?string}>> */
    public function forOwner(User $owner): array
    {
        $this->authority->owner($owner);
        $entries = ContentTranslation::query()->whereNotNull('draft_slot')
            ->whereIn('source_id', TranslationSource::query()->where('owner_id', $owner->id)->where('kind', 'draft')->select('id'))
            ->with('source')->get();
        if ($entries->isEmpty()) {
            return [];
        }
        $pages = self::pages();
        $suggestions = [];
        foreach ($entries as $entry) {
            // A concurrent re-request can replace an entry between eager-load queries.
            if (! $entry->source || ! DraftPassage::matches($owner, $entry, $pages)) {
                continue;
            }
            $pending = in_array($entry->status, ['working', 'pending'], true);
            $expired = $pending && ($entry->updated_at->lte(now()->subMinutes(3)) || $entry->source_version !== $pages['en']->version);
            $suggestions[$entry->target][$entry->source->field] = [
                'id' => $entry->id, 'status' => $expired ? 'failed' : ($pending ? 'pending' : $entry->status),
                'text' => $entry->text, 'failure' => $expired ? 'expired' : $entry->failure,
            ];
        }

        return $suggestions;
    }

    // Called inside the same administrative transaction as the reviewed draft write.
    public function value(User $owner, string $id, string $locale, string $field): string
    {
        $this->authority->owner($owner);
        $entry = ContentTranslation::query()->where('draft_slot', DraftPassage::slot($owner, $locale, $field))
            ->where('status', 'ready')->with('source')->first();
        if (! $entry || $entry->id !== $id || $entry->text === null || ! DraftPassage::matches($owner, $entry, self::pages())) {
            throw FieldMessages::failure('version', 'publishing.contentStale');
        }

        return $entry->text;
    }
}
