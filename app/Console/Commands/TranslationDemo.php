<?php

declare(strict_types=1);

namespace App\Console\Commands;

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
        FixtureTranslations::seed();
        $this->info('Open /translation-demo on the loopback address.');

        return self::SUCCESS;
    }
}
