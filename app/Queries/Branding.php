<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\BrandingRevision;
use App\Models\PublicContentRevision;
use App\Services\Access\Authority;
use App\Support\Content\BrandAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final readonly class Branding
{
    public function __construct(private Authority $authority) {}

    public function published(): ?BrandingRevision
    {
        return BrandingRevision::whereNotNull('published_at')->orderByDesc('version')->first();
    }

    /** @return array<string,string> */
    private function urls(?BrandingRevision $revision): array
    {
        $urls = [];
        if ($revision) {
            $path = $revision->published_at ? '/brand/' : '/owner/branding/';
            foreach (array_keys($revision->assets()) as $asset) {
                $urls[$asset] = $path.$revision->version.'/'.$asset;
            }
        }

        return $urls;
    }

    /**
     * Read both published revisions in one PostgreSQL snapshot. Only public
     * pages need the full editorial fields, other layouts select two labels.
     *
     * @return array{content:array{locale:string, revision:int, fields:array<string,string>, popular:list<string>}, branding:array<string,mixed>}
     */
    public function publicRelease(string $locale, bool $labelsOnly = false): array
    {
        $copy = PublishedContent::approved($locale)->select('locale', 'version', 'popular');
        if ($labelsOnly) {
            $copy->selectRaw("jsonb_build_object('name', fields->>'name','logoAlt', coalesce(fields->>'logoAlt', '')) AS fields");
        } else {
            $copy->addSelect('fields');
        }
        $branding = BrandingRevision::whereNotNull('published_at')->orderByDesc('version')
            ->select(['version', 'published_at', ...array_keys(BrandAssets::OUTPUTS)])->limit(1);
        $row = DB::query()->fromRaw('(SELECT 1) AS base')
            ->leftJoinSub($copy, 'text_release', fn ($join) => $join->whereRaw('TRUE'))
            ->leftJoinSub($branding, 'assets', fn ($join) => $join->whereRaw('TRUE'))
            ->selectRaw('text_release.*, to_jsonb(assets) AS branding')->first();
        $brand = $row->branding ? (new BrandingRevision)->newFromBuilder(json_decode($row->branding, true, flags: JSON_THROW_ON_ERROR)) : null;
        $content = $row->locale ? (new PublicContentRevision)->newFromBuilder((array) $row)->content() : PublishedContent::fallback();

        return ['content' => $content, 'branding' => $this->identity($brand, $content['fields'], $content['locale'])];
    }

    /**
     * @param  array<string,string>  $fields
     * @return array<string,mixed>
     */
    private function identity(?BrandingRevision $revision, array $fields, string $locale): array
    {
        return ['name' => $fields['name'], 'logoAlt' => $fields['logoAlt'] ?? '', 'locale' => $locale,
            'version' => $revision->version ?? 0, 'assets' => $this->urls($revision)];
    }

    /** @return array<string,mixed> */
    public function shared(Request $request): array
    {
        if ($request->attributes->has('publishedBranding')) {
            return $request->attributes->get('publishedBranding');
        }
        if ($request->routeIs('owner.content.preview') && $request->attributes->has('previewFields')) {
            $this->authority->owner($request->user());
            $version = $request->query('branding');
            if ($version === null) {
                $brand = $this->published();
            } else {
                abort_unless(is_string($version) && preg_match('/^(0|[1-9][0-9]{0,9})$/D', $version) && (int) $version <= 2147483647, 422);
                $brand = $version === '0' ? null : BrandingRevision::where('version', (int) $version)
                    ->where('creator_id', $request->user()->id)->whereNull('discarded_at')->firstOrFail();
            }

            return $this->identity($brand, $request->attributes->get('previewFields'), app()->getLocale());
        }

        return $this->publicRelease(app()->getLocale(), true)['branding'];
    }

    /** @return array<string,mixed> */
    public function editor(Request $request): array
    {
        $this->authority->owner($request->user());
        $last = BrandingRevision::orderByDesc('version')->first();
        $published = $last?->published_at ? $last : $this->published();
        $page = max(1, min(100000, $request->integer('brandPage', 1)));
        $history = BrandingRevision::whereNotNull('published_at')->orderByDesc('version')->simplePaginate(5, ['*'], 'brandPage', $page);
        $draft = $last?->draft() ? $last : null;

        return [
            'version' => $last->version ?? 0, 'publishedVersion' => $published->version ?? 0, 'publishedId' => $published->id ?? 0,
            'hasDraft' => (bool) $draft, 'assets' => $this->urls($draft ?? $published),
            'page' => $page, 'more' => $history->hasMorePages(),
            'history' => array_map(fn (BrandingRevision $item) => ['id' => $item->id, 'version' => $item->version,
                'publisher' => $item->publisher_id, 'time' => $item->published_at?->toISOString(), 'assets' => $this->urls($item)], $history->items()),
            'feedback' => $request->session()->get('brand_notice'),
        ];
    }
}
