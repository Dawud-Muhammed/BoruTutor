<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\PublicContentRevision;
use App\Models\User;
use App\Queries\Access\Pages;
use App\Services\Access\Authority;
use App\Support\Content\FieldReviews;
use App\Support\Content\SiteFields;

final readonly class ContentEditor
{
    public function __construct(private Authority $authority, private ReferenceData $references) {}

    /** @return array<string,mixed> */
    public function show(User $actor, string $locale): array
    {
        $this->authority->owner($actor);

        // Suggestion polls still require Owner access, but only need the requested props.
        return [
            'brandingEditor' => fn () => app(Branding::class)->editor(request()),
            'edition' => fn () => $this->edition($locale),
            'subjects' => fn () => array_column($this->references->search('subject'), 'code'),
            'sections' => SiteFields::sections(),
            'optional' => SiteFields::OPTIONAL,
            'publishedLocales' => fn () => PublicContentRevision::whereNotNull('published_at')->distinct()->pluck('locale')->all(),
            'history' => fn () => $this->history($locale),
        ];
    }

    /** @return array<string,mixed> */
    private function edition(string $locale): array
    {
        $query = PublicContentRevision::where('locale', $locale)->orderByDesc('version');
        $current = $query->first();
        $live = $current?->published_at ? $current : $query->whereNotNull('published_at')->first();

        $starter = PublishedContent::initial($locale);
        $fields = $current->fields ?? $starter;
        $marketplace = array_intersect_key($starter, array_flip(['workBody', 'howChoose', 'faqAvailabilityA']));

        return [
            'marketplace' => array_diff_assoc($marketplace, $fields),
            'locale' => $locale, 'version' => $current->version ?? 0,
            'id' => $current?->id, 'draft' => $current && ! $current->published_at,
            'fields' => $fields,
            'popular' => $current->popular ?? [],
            'live' => $live?->content(),
        ];
    }

    /** @return array<string,mixed> */
    private function history(string $locale): array
    {
        $published = PublicContentRevision::where('locale', $locale)->whereNotNull('published_at')->orderByDesc('version');
        $english = $locale === 'en' ? null : (FieldReviews::english(true)->fields ?? PublishedContent::initial('en'));

        return Pages::present($published->paginate(5), static fn (PublicContentRevision $item): array => [
            'id' => $item->id, 'version' => $item->version, 'time' => $item->published_at?->toISOString(),
            'publisher' => $item->publisher_id, 'outdated' => $english === null ? [] : array_keys(array_intersect(FieldReviews::states($item, $english), ['outdated', 'missing'])),
            'reviews' => array_count_values(array_column($item->reviews ?? [], 'mode')), 'fields' => $item->fields, 'popular' => $item->popular,
        ]);
    }

    /** @return array{locale:string, revision:int, fields:array<string,string>, popular:list<string>} */
    public function preview(User $actor, int $revision, ?int $version): array
    {
        $this->authority->owner($actor);
        $record = PublicContentRevision::findOrFail($revision);
        abort_if($version !== null && $record->version !== $version, 409);
        SiteFields::validate($record->fields, complete: true);

        return $record->content();
    }
}
