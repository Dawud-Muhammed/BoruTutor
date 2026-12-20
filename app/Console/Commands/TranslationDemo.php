<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\AiFailure;
use App\Services\Translation\FixtureTranslations;
use Illuminate\Console\Command;

final class TranslationDemo extends Command
{
    protected $signature = 'translations:demo';

    protected $description = 'Create fictional content for the local translation demo';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing') || config('ai.demo') !== true) {
            $this->error('The translation demo requires a local or testing environment with AI_DEMO_ENABLED=true.');

            return self::FAILURE;
        }
        if (config('ai.fake') === true) {
            FixtureTranslations::seed();
            $this->info('Four simulated translation samples are ready.');
        } else {
            try {
                FixtureTranslations::seedLive();
            } catch (AiFailure) {
                $this->error('The local sample has changed or is no longer published. No content was overwritten.');

                return self::FAILURE;
            }
            $this->info('The fictional English sample is ready. This command makes no OpenAI requests.');
        }
        $this->info('Open /translation-demo on the loopback address.');

        return self::SUCCESS;
    }
}
