<?php

declare(strict_types=1);

namespace App\Actions\Translation;

use App\Jobs\TranslateContent;
use App\Models\ContentTranslation;
use App\Models\TranslationSource;
use App\Models\User;
use App\Policies\TranslationSourcePolicy;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiGateway;
use App\Support\Localization\Languages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final readonly class ResolveTranslation
{
    private const MAX_ATTEMPTS = 3;

    private const COOLDOWN_SECONDS = 600;

    public function __construct(private TranslationSourcePolicy $policy, private AiGateway $gateway, private AiAccess $access) {}

    /** @return array<string,string|bool|null> */
    public function execute(string $id, string $target, ?User $viewer, string $scope, bool $request = true, bool $retry = false, bool $inline = false, ?string $revision = null): array
    {
        abort_unless(Languages::valid($target) !== null, 422);
        $result = DB::transaction(function () use ($id, $target, $viewer, $scope, $request, $retry, $inline, $revision) {
            $source = TranslationSource::query()->lockForUpdate()->findOrFail($id);
            abort_unless($this->policy->view($viewer, $source), 404);
            abort_if($revision !== null && $revision !== $source->revision, 409);
            $content = $source->content() + ['target' => $target];
            $original = $content + ['text' => null, 'origin' => null];
            if ($target === $source->language || ! preg_match('/\pL/u', str_replace($source->protected_terms ?? [], '', $content['original']))) {
                return $original + ['status' => 'original'];
            }
            $entry = ContentTranslation::query()->where('source_id', $id)->where('target', $target)->lockForUpdate()->first();
            if ($entry && $entry->origin !== 'ai') {
                return $content + ['status' => 'ready', 'text' => $entry->text, 'origin' => $entry->origin];
            }
            if (! $this->policy->external($source) || ! $this->gateway->available('translation')) {
                return $original + ['status' => 'disabled'];
            }

            $provider = config('ai.fake') ? 'simulation' : 'openai';
            if ($entry && ($entry->provider !== $provider || ($entry->model === 'simulation') !== ($provider === 'simulation'))) {
                return $original + ['status' => 'disabled'];
            }

            $limitKey = "translation:$scope:{$source->id}:{$source->revision}:$target";
            if ($entry) {
                if ($entry->status === 'ready') {
                    if ($entry->detected === $target && $entry->text === $content['original']) {
                        return $original + ['status' => 'original'];
                    }

                    return $content + ['status' => 'ready', 'text' => $entry->text, 'origin' => 'ai', 'provider' => $provider];
                }
                if ($entry->status !== 'failed' && $entry->updated_at->gt(now()->subMinutes(3))) {
                    return $original + ['status' => 'pending'];
                }
                $exhausted = $entry->attempts >= self::MAX_ATTEMPTS;
                // A viewer's exhausted allowance must not block another viewer of a public item.
                $retryable = in_array($entry->failure, ['limit', 'busy'], true)
                    ? ! RateLimiter::tooManyAttempts($limitKey, self::MAX_ATTEMPTS)
                    : ! $exhausted || $entry->updated_at->lte(now()->subSeconds(self::COOLDOWN_SECONDS));
                if (! $request || ! $retry || ! $retryable) {
                    return $original + ['status' => 'failed', 'retryable' => $retryable];
                }
                if ($exhausted) {
                    // Old queue callbacks and usage reservations refer to the previous UUID.
                    $entry->delete();
                    $entry = null;
                }
            } elseif (! $request) {
                return $original + ['status' => 'original', 'canGenerate' => $provider === 'openai'];
            }
            $grant = $this->access->jobGrant();
            if ($provider === 'openai' && $grant === null) {
                return $original + ['status' => 'disabled'];
            }
            $entry ??= new ContentTranslation;
            $entry->source_id = $id;
            $entry->revision = $source->revision;
            $entry->target = $target;
            $entry->origin = 'ai';
            $entry->status = 'pending';
            $entry->provider = $provider;
            $entry->model = $this->gateway->model('translation');
            $entry->failure = null;
            $entry->attempts = ($entry->attempts ?? 0) + 1;
            $entry->save();
            RateLimiter::hit($limitKey, self::COOLDOWN_SECONDS);
            $job = new TranslateContent($id, $entry->id, $entry->attempts, $scope, $grant);
            if ($provider === 'openai') {
                $job->onQueue('ai-'.$this->access->mode());
            }
            if ($inline) {
                return $job;
            }
            dispatch($job)->afterCommit();

            return $original + ['status' => 'pending'];
        });
        if ($result instanceof TranslateContent) {
            app()->call([$result, 'handle']);

            return $this->execute($id, $target, $viewer, $scope, request: false, revision: $revision);
        }

        return $result;
    }
}
