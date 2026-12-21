<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TranslationSource;
use App\Models\User;
use App\Services\Translation\FixtureTranslations;
use App\Services\Translation\PublicPassage;
use App\Services\Translation\PublishedPassage;

final class TranslationSourcePolicy
{
    public function view(?User $viewer, TranslationSource $source): bool
    {
        if (in_array($source->kind, ['tutor', 'work'], true)) {
            return PublicPassage::current($source);
        }
        if ($source->kind === 'site') {
            return $viewer && $viewer->id === $source->owner_id && $viewer->privilegedReady() && PublishedPassage::current($source);
        }
        if (! app()->environment('local', 'testing') || config('ai.demo') !== true || ! $source->published) {
            return false;
        }

        $enabled = match ($source->kind) {
            'demo' => config('ai.fake') === true,
            'live_sample' => config('ai.fake') === false && FixtureTranslations::matchesLiveSample($source),
            default => false,
        };

        return $enabled && ($source->public || ($viewer?->isEligible() && $viewer->id === $source->owner_id));
    }

    public function external(TranslationSource $source): bool
    {
        if ($source->kind === 'site') {
            return PublishedPassage::current($source);
        }

        return $source->public && $source->allow_external && $this->view(null, $source);
    }
}
