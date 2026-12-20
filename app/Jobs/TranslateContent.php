<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Exceptions\AiFailure;
use App\Models\ContentTranslation;
use App\Models\TranslationSource;
use App\Policies\TranslationSourcePolicy;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiGateway;
use App\Services\Translation\TranslateText;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class TranslateContent implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public int $backoff = 5;

    public function __construct(
        public readonly string $sourceId,
        public readonly string $translationId,
        public readonly int $attempt,
        public readonly string $scope,
        private readonly ?string $grant = null,
    ) {
        $this->onConnection('database');
    }

    public function handle(TranslateText $translator, TranslationSourcePolicy $policy, AiGateway $gateway, AiAccess $access): void
    {
        $claim = DB::transaction(function () use ($policy, $gateway, $access) {
            [$source,$entry] = $this->lock();
            if (! $source || ! $entry || $entry->status !== 'pending') {
                return null;
            }
            if (! $this->eligible($source, $entry, $policy, $gateway, $access)) {
                $entry->delete();

                return null;
            }
            $entry->status = 'working';
            $entry->save();

            return [$source, $entry];
        });
        if (! $claim) {
            return;
        }
        [$source,$entry] = $claim;
        $failure = null;
        $result = null;
        try {
            $result = $translator->execute($source, $entry, $this->scope);
        } catch (AiFailure $e) {
            $failure = $e->reason;
        }
        $busy = $failure === 'busy' && $this->attempts() < $this->tries && $this->job;
        DB::transaction(function () use ($policy, $gateway, $access, $result, $failure, $busy): void {
            [$source,$entry] = $this->lock();
            if (! $source || ! $entry || $entry->status !== 'working') {
                return;
            }
            if (! $this->eligible($source, $entry, $policy, $gateway, $access)) {
                $entry->delete();

                return;
            }
            $entry->status = $busy ? 'pending' : ($failure ? 'failed' : 'ready');
            $entry->failure = $busy ? null : $failure;
            $entry->text = $result['translation'] ?? null;
            $entry->detected = $result['source'] ?? null;
            $entry->save();
        });
        if ($busy) {
            $this->release($this->backoff * $this->attempts());
        }
    }

    public function failed(): void
    {
        DB::transaction(function (): void {
            [, $entry] = $this->lock();
            if ($entry && in_array($entry->status, ['working', 'pending'], true)) {
                $entry->status = 'failed';
                $entry->failure = 'unavailable';
                $entry->save();
            }
        });
    }

    /** @return array{?TranslationSource,?ContentTranslation} */
    private function lock(): array
    {
        $source = TranslationSource::query()->lockForUpdate()->find($this->sourceId);
        $entry = ContentTranslation::query()->where('source_id', $this->sourceId)
            ->where('attempts', $this->attempt)->where('origin', 'ai')
            ->lockForUpdate()->find($this->translationId);

        return [$source, $entry];
    }

    private function eligible(TranslationSource $source, ContentTranslation $entry, TranslationSourcePolicy $policy, AiGateway $gateway, AiAccess $access): bool
    {
        return $source->revision === $entry->revision && $entry->target !== $source->language
            && $policy->external($source) && $access->acceptsGrant($this->grant ?? null) && $gateway->available('translation')
            && $entry->provider === (config('ai.fake') ? 'simulation' : 'openai')
            && $entry->model === $gateway->model('translation');
    }
}
