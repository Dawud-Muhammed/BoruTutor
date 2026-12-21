<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\PublicContentRevision;
use App\Support\Content\FieldReviews;
use App\Support\Content\SiteFields;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class TranslationWorkspace
{
    /** Latest draft and live release per locale, independent of the length of history.
     * @return array<string,mixed>
     */
    public function overview(): array
    {
        $current = $live = [];
        $rows = PublicContentRevision::query()
            ->selectRaw('DISTINCT ON (locale, (published_at IS NULL)) *')
            ->orderBy('locale')->orderByRaw('(published_at IS NULL) DESC')->orderByDesc('version')->get();
        foreach ($rows as $row) {
            $current[$row->locale] ??= $row;
            if ($row->published_at) {
                $live[$row->locale] = $row;
            }
        }
        $source = $current['en']->fields ?? PublishedContent::initial('en');
        $pages = [];
        foreach ($current as $locale => $page) {
            $published = $live[$locale] ?? null;
            $states = $locale === 'en' ? [] : FieldReviews::states($page, $source);
            $fields = $page->fields;
            $pages[$locale] = [
                'id' => $page->id, 'version' => $page->version, 'draft' => ! $page->published_at,
                'fields' => $fields, 'popular' => $page->popular,
                'live' => $published?->content(), 'states' => $states,
                'complete' => ! in_array('', array_diff_key($fields, array_flip(SiteFields::OPTIONAL)), true),
                'changed' => array_keys(array_diff_assoc($fields, $published->fields ?? [])),
            ];
        }

        return ['editions' => $pages, 'translatable' => SiteFields::translatable(), 'restorable' => $this->restorable($live)];
    }

    /**
     * Distinct groups still live in full are disjoint, so at most six groups
     * and six previous revisions reach the editor, regardless of history size.
     *
     * @param  array<string,PublicContentRevision>  $live
     * @return list<array<string,mixed>>
     */
    private function restorable(array $live): array
    {
        if (! $live) {
            return [];
        }
        $active = array_map(static fn (PublicContentRevision $row): int => $row->id, $live);
        $groups = DB::table('content_releases')->whereRaw('published <@ ?::jsonb', [json_encode($active, JSON_THROW_ON_ERROR)])
            ->orderByDesc('id')->limit(count($active))->get();
        $previous = [];
        $ids = [];
        foreach ($groups as $group) {
            $previous[$group->id] = json_decode($group->previous, true, flags: JSON_THROW_ON_ERROR);
            $ids = array_merge($ids, array_values($previous[$group->id]));
        }
        if (! $ids) {
            return [];
        }
        $prior = PublicContentRevision::whereNotNull('published_at')->whereIn('id', $ids)->get()->keyBy('id');
        $available = [];
        foreach ($groups as $group) {
            $pages = [];
            $versions = $previous[$group->id];
            $english = isset($versions['en']) ? $prior->get($versions['en']) : ($live['en'] ?? null);
            foreach ($versions as $locale => $id) {
                $row = $prior->get($id);
                if (! $row || $row->locale !== $locale) {
                    continue 2;
                }
                $states = $locale === 'en' ? [] : FieldReviews::states($row, $english->fields ?? PublishedContent::initial('en'));
                $pages[$locale] = $row->content() + ['id' => $id, 'pending' => array_keys(array_intersect($states, ['missing', 'unreviewed', 'outdated']))];
            }
            $available[] = ['id' => $group->id, 'before' => $pages, 'brand' => $group->published_brand, 'priorBrand' => $group->previous_brand,
                'actor' => $group->publisher_id, 'time' => CarbonImmutable::parse($group->created_at)->toISOString()];
        }

        return $available;
    }
}
