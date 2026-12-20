<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PublicContentRevision;
use App\Queries\PublishedContent;
use App\Queries\ReferenceData;
use App\Support\Content\SiteFields;
use App\Support\Localization\Languages;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class PublicContentSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(static function (): void {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('borututor.access'))");
            $active = array_column(app(ReferenceData::class)->search('subject', lock: true), 'code');
            $popular = array_values(array_intersect(PublishedContent::POPULAR, $active));
            foreach (array_keys(Languages::SUPPORTED) as $locale) {
                if (PublicContentRevision::where('locale', $locale)->exists()) {
                    continue;
                }
                $fields = SiteFields::validate(PublishedContent::initial($locale), complete: true);
                PublicContentRevision::forceCreate([
                    'locale' => $locale, 'version' => 1, 'fields' => $fields,
                    'popular' => $popular, 'published_at' => now(),
                ]);
            }
        });
    }
}
