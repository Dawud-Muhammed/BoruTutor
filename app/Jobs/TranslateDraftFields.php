<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AccountCategory;
use App\Exceptions\AiFailure;
use App\Models\ContentTranslation;
use App\Models\TranslationSource;
use App\Models\User;
use App\Queries\DraftSuggestions;
use App\Services\Access\Authority;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiScope;
use App\Services\Translation\DraftPassage;
use App\Services\Translation\TranslateDraftText;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class TranslateDraftFields implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @param array<string,string> $entries */
    public function __construct(
        private readonly int $actor,
        private readonly string $scope,
        private readonly string $usageScope,
        public readonly string $target,
        private readonly array $entries,
        private readonly ?string $grant,
        private readonly int $expires,
    ) {
        $this->onConnection('database');
    }

    public function handle(TranslateDraftText $translate, Authority $authority, AiAccess $access): void
    {
        $claimed = $authority->reviewTransaction(fn () => $this->transition($access));
        if (! $claimed) {
            return;
        }

        // Claim before making the call. One operation key covers the whole
        // request, including a redelivered job or a duplicate queue callback.
        $operation = 'cms.'.hash('sha256', implode('|', $this->entries));
        $busy = false;
        try {
            $results = $translate->execute($claimed, $this->target, $this->usageScope, $operation);
        } catch (AiFailure $e) {
            $busy = $e->reason === 'busy' && $this->attempts() < $this->tries && $this->job;
            $results = array_fill_keys(array_keys($claimed), $e);
        }
        $authority->reviewTransaction(fn () => $this->transition($access, $results, $busy));
        if ($busy) {
            $this->release(5 * $this->attempts());
        }
    }

    public function failed(): void
    {
        DB::table('content_translations')->whereIn('id', array_values($this->entries))
            ->whereNotNull('draft_slot')->whereIn('status', ['working', 'pending'])
            ->update(['status' => 'failed', 'failure' => 'unavailable', 'updated_at' => now()]);
    }

    /**
     * Check the exact source version and the selected target values on both
     * sides of the provider call. Another target field may change independently.
     *
     * @param  array<string,string|AiFailure>|null  $results
     * @return array<string,TranslationSource>
     */
    private function transition(AiAccess $access, ?array $results = null, bool $busy = false): array
    {
        $owner = User::query()->sharedLock()->find($this->actor);
        $eligible = $owner && $owner->category === AccountCategory::Owner && $owner->privilegedReady()
            && $this->expires > time() && hash_equals($this->scope, AiScope::forActor($owner))
            && $access->acceptsGrant($this->grant) && $access->available('translation');
        $pages = DraftSuggestions::pages();
        $entries = ContentTranslation::query()->whereIn('id', array_values($this->entries))
            ->where('status', $results === null ? 'pending' : 'working')->whereNotNull('draft_slot')
            ->with('source')->lockForUpdate()->get();
        $claimed = [];
        foreach ($entries as $entry) {
            $source = $entry->source;
            if (! $source) {
                continue;
            }
            $field = $source->field;
            $valid = $eligible && ($this->entries[$field] ?? null) === $entry->id
                && $this->target === $entry->target && $entry->source_version === ($pages['en']->version ?? null)
                && DraftPassage::matches($owner, $entry, $pages);

            if (! $valid) {
                $entry->status = 'failed';
                $entry->failure = 'expired';
            } elseif ($results === null) {
                $entry->status = 'working';
                $claimed[$field] = $source;
            } elseif ($busy) {
                $entry->status = 'pending';
            } elseif (is_string($results[$field] ?? null)) {
                $entry->text = $results[$field];
                $entry->status = 'ready';
                $entry->detected = 'en';
            } else {
                $entry->status = 'failed';
                $entry->failure = $results[$field]->reason ?? 'invalid';
            }
            $entry->saveOrFail();
        }

        return $claimed;
    }
}
