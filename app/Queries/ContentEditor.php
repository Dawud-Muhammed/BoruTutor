<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\PublicContentRevision;
use App\Models\User;
use App\Queries\Access\Pages;
use App\Services\Access\Authority;
use App\Support\Content\SiteFields;

final readonly class ContentEditor
{
    public function __construct(private Authority $authority, private ReferenceData $references) {}

    /** @return array<string,mixed> */
    public function show(User $actor, string $locale): array
    {
        $this->authority->owner($actor);
        $query = PublicContentRevision::where('locale', $locale)->orderByDesc('version');
        $current = (clone $query)->first();
        $published = $query->whereNotNull('published_at');
        $live = $current?->published_at ? $current : (clone $published)->first();

        return [
            'edition' => [
                'locale' => $locale, 'version' => $current->version ?? 0,
                'id' => $current?->id, 'draft' => $current && ! $current->published_at,
                'fields' => $current->fields ?? PublishedContent::initial($locale),
                'popular' => $current->popular ?? [],
                'live' => $live?->content(),
            ],
            'subjects' => array_column($this->references->search('subject'), 'code'),
            'sections' => SiteFields::sections(),
            'optional' => SiteFields::OPTIONAL,
            'publishedLocales' => PublicContentRevision::whereNotNull('published_at')->distinct()->pluck('locale')->all(),
            'history' => Pages::present($published->paginate(5), static fn (PublicContentRevision $item): array => [
                'id' => $item->id, 'version' => $item->version, 'time' => $item->published_at?->toISOString(),
                'publisher' => $item->publisher_id, 'fields' => $item->fields, 'popular' => $item->popular,
            ]),
        ];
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
