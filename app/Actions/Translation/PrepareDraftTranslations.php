<?php

declare(strict_types=1);

namespace App\Actions\Translation;

use App\Exceptions\AiFailure;
use App\Jobs\TranslateDraftFields;
use App\Models\ContentTranslation;
use App\Models\PublicContentRevision;
use App\Models\TranslationSource;
use App\Models\User;
use App\Queries\DraftSuggestions;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiScope;
use App\Services\Translation\DraftPassage;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Str;

final readonly class PrepareDraftTranslations
{
    public function __construct(
        private Authority $authority,
        private AccessAudit $audit,
        private AiAccess $access,
        private AiGateway $gateway,
    ) {}

    /**
     * @param  array<string,int>  $targets
     * @param  array<string,list<string>>  $fields
     * @param  list<string>  $terms
     */
    public function execute(User $actor, string $scope, int $sourceVersion, array $targets, array $fields, array $terms, bool $retry, int $confirmedUntil): void
    {
        $this->authority->admin($actor, function (User $owner) use ($scope, $sourceVersion, $targets, $fields, $terms, $retry, $confirmedUntil): void {
            abort_unless(hash_equals(AiScope::forActor($owner), $scope) && $confirmedUntil > time(), 409);
            $grant = $this->access->jobGrant();
            abort_unless($this->access->siteTranslation(request()) && (config('ai.fake') || $grant !== null), 403);

            $pages = DraftSuggestions::pages();
            foreach (['en' => $sourceVersion] + $targets as $locale => $version) {
                abort_if(($pages[$locale]->version ?? null) !== $version, 409);
            }

            $sources = $this->sources($owner, $pages['en'], array_unique(array_merge(...array_values($fields))), $terms);
            $slots = [];
            foreach ($fields as $locale => $selected) {
                foreach ($selected as $field) {
                    $slots[DraftPassage::slot($owner, $locale, $field)] = [$locale, $field];
                }
            }
            $entries = ContentTranslation::query()->whereIn('draft_slot', array_keys($slots))->lockForUpdate()->get()->keyBy('draft_slot');
            $insert = $remove = $jobs = [];
            foreach ($slots as $slot => [$locale, $field]) {
                $current = $entries->get($slot);
                $next = $this->variant($current, $sources[$field], $slot, $sourceVersion, $pages[$locale], $retry);
                if (! $next) {
                    continue;
                }
                if ($current) {
                    $remove[] = $current->id;
                }
                $insert[] = $next->getAttributes();
                if ($next->status === 'pending') {
                    $jobs[$locale][$field] = $next->id;
                }
            }

            if ($remove) {
                ContentTranslation::query()->whereIn('id', $remove)->delete();
            }
            if ($insert) {
                ContentTranslation::query()->insert($insert);
                TranslationSource::query()->where('kind', 'draft')->where('owner_id', $owner->id)
                    ->whereNotIn('id', ContentTranslation::query()->select('source_id'))->delete();
            }
            foreach ($jobs as $locale => $entriesByField) {
                foreach ($this->batches($entriesByField, $sources) as $batch) {
                    $job = new TranslateDraftFields($owner->id, $scope, AiScope::usage($owner, $scope), $locale, $batch, $grant, min($confirmedUntil, time() + 180));
                    if (! config('ai.fake')) {
                        $job->onQueue('ai-'.$this->access->mode());
                    }
                    dispatch($job)->afterCommit();
                }
            }
            $this->audit->record($owner, 'content.suggestion', 'content', $pages['en']->id, after: ['version' => $sourceVersion]);
        });
    }

    /**
     * @param  array<int,string>  $fields
     * @param  list<string>  $terms
     * @return array<string,TranslationSource>
     */
    private function sources(User $owner, PublicContentRevision $english, array $fields, array $terms): array
    {
        $references = $passages = [];
        try {
            foreach ($fields as $field) {
                $passages[$field] = new DraftPassage($owner, $english, $field, $terms);
                $references[] = $passages[$field]->reference;
            }
        } catch (AiFailure) {
            throw FieldMessages::failure('form', 'ai.contentUnavailable');
        }

        $sources = TranslationSource::query()->where('kind', 'draft')->where('owner_id', $owner->id)
            ->whereIn('reference', $references)->get()->keyBy('field')->all();
        $insert = [];
        foreach (array_diff_key($passages, $sources) as $field => $passage) {
            $source = (new TranslationSource)->forceFill([
                'id' => (string) Str::uuid(), 'kind' => 'draft', 'field' => $field,
                'reference' => $passage->reference, 'revision' => (string) Str::uuid(),
                'language' => 'en', 'owner_id' => $owner->id, 'original' => $passage->original,
                'protected_terms' => $passage->terms, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $insert[] = $source->getAttributes();
            $sources[$field] = $source;
        }
        if ($insert) {
            TranslationSource::query()->insert($insert);
        }

        return $sources;
    }

    private function variant(?ContentTranslation $current, TranslationSource $source, string $slot, int $version, PublicContentRevision $target, bool $retry): ?ContentTranslation
    {
        $fingerprint = DraftPassage::target($target, $source->field);
        $cached = null;
        $attempt = 1;
        if ($current && $current->source_id === $source->id && $current->revision === $source->revision) {
            $sameTarget = $current->target_fingerprint === $fingerprint;
            if ($current->status === 'ready') {
                if ($sameTarget) {
                    return null;
                }
                // Only another explicit request can re-offer a previous suggestion
                // after a manual edit. It gets a fresh ID bound to that edit.
                $cached = $current->text;
            } elseif ($current->source_version === $version && $sameTarget) {
                $pending = $current->status !== 'failed' && $current->updated_at->gt(now()->subMinutes(3));
                if ($pending || ! $retry || ($current->attempts >= 3 && $current->updated_at->gt(now()->subMinutes(10)))) {
                    return null;
                }
                $attempt = $current->attempts % 3 + 1;
            }
        }

        return (new ContentTranslation)->forceFill([
            'id' => (string) Str::uuid(), 'draft_slot' => $slot,
            'source_id' => $source->id, 'revision' => $source->revision, 'target' => $target->locale,
            'source_version' => $version, 'target_version' => $target->version, 'target_fingerprint' => $fingerprint,
            'origin' => 'ai', 'provider' => config('ai.fake') ? 'simulation' : 'openai',
            'model' => $this->gateway->model('translation'), 'attempts' => $attempt,
            'status' => $cached === null ? 'pending' : 'ready', 'text' => $cached,
            'detected' => $cached === null ? null : 'en', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string,string>  $entries
     * @param  array<string,TranslationSource>  $sources
     * @return iterable<array<string,string>>
     */
    private function batches(array $entries, array $sources): iterable
    {
        $batch = [];
        $length = 0;
        $limit = min(600, (int) config('ai.max_output_tokens'));
        foreach ($entries as $field => $id) {
            $size = mb_strlen($sources[$field]->original) + 24;
            if ($batch && ($size + $length > $limit || count($batch) >= 8)) {
                yield $batch;
                $batch = [];
                $length = 0;
            }
            $batch[$field] = $id;
            $length += $size;
        }

        if ($batch) {
            yield $batch;
        }
    }
}
