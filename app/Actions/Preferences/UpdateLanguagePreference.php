<?php

declare(strict_types=1);

namespace App\Actions\Preferences;

use App\Models\User;
use App\Support\Localization\FieldMessages;
use App\Support\Localization\Languages;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

final readonly class UpdateLanguagePreference
{
    public function __construct(private Session $session) {}

    public function execute(?User $actor, string $locale): string
    {
        if (! Languages::valid($locale)) {
            throw FieldMessages::failure('locale', 'validation.locale');
        }
        if ($actor) {
            abort_unless($actor->can('manage', $actor), 403);
            if ($actor->locale !== $locale) {
                DB::transaction(static function () use ($actor, $locale): void {
                    $owner = $actor->lockForAccountChange();
                    if ($owner->locale !== $locale) {
                        $owner->locale = $locale;
                        $owner->save();
                    }
                });
                $actor->locale = $locale;
                $actor->syncOriginalAttribute('locale');
            }
            $this->session->forget('language_choice');
        } else {
            $this->session->put('language_choice', $locale);
        }
        self::remember($locale);

        return $locale;
    }

    public static function remember(string $locale): void
    {
        Cookie::queue('locale', Languages::valid($locale) ?? Languages::DEFAULT, 525600, '/', null, null, true, false, 'lax');
    }

    public function onLogin(User $user): void
    {
        // A detected language or a previous account's cookie must never change a member record.
        $choice = Languages::valid($this->session->pull('language_choice'));
        if ($choice && $user->isEligible()) {
            $this->execute($user, $choice);
        } elseif ($saved = Languages::valid($user->locale)) {
            self::remember($saved);
        }
    }
}
