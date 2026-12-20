<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TranslationSource;
use App\Models\User;

final class TranslationSourcePolicy
{
    public function view(?User $viewer, TranslationSource $source): bool
    {
        if (! app()->environment('local', 'testing') || ! $source->published) {
            return false;
        }

        $enabled = match ($source->kind) {
            'demo' => config('ai.demo') === true,
            'live_sample' => app()->runningInConsole() && config('ai.live_tests') === true,
            default => false,
        };

        return $enabled && ($source->public || ($viewer?->isEligible() && $viewer->id === $source->owner_id));
    }

    public function external(TranslationSource $source): bool
    {
        return $source->public && $source->allow_external && $this->view(null, $source);
    }
}
