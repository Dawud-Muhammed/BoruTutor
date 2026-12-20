<?php

declare(strict_types=1);

namespace App\Actions\Preferences;

use App\Data\DisplayPreferences;
use App\Models\User;
use App\Support\Localization\FieldMessages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final readonly class UpdateDisplayPreferences
{
    public function __construct(private Request $request) {}

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, bool|int|string>
     */
    public function execute(?User $actor, array $changes): array
    {
        if (! DisplayPreferences::accepts($changes)) {
            throw FieldMessages::failure('preferences', 'common.preferencesError');
        }
        if (! $actor) {
            $current = DisplayPreferences::guest($this->request);
            $next = array_replace($current, $changes);
            if ($current !== $next) {
                $this->request->session()->put(DisplayPreferences::GUEST_KEY, Crypt::encryptString(json_encode($next, JSON_THROW_ON_ERROR)));
            }

            return $next;
        }

        return DB::transaction(static function () use ($actor, $changes): array {
            $owner = $actor->lockForAccountChange();
            $current = DisplayPreferences::member($owner);
            $next = array_replace($current, $changes);
            if ($current !== $next) {
                $owner->display_preferences = $next === DisplayPreferences::DEFAULTS ? null : $next;
                $owner->display_revision++;
                $owner->save();
            }

            // A confirmation can wrap this operation in a larger transaction.
            DB::afterCommit(static function () use ($actor, $owner): void {
                $actor->setRawAttributes([
                    ...$actor->getAttributes(),
                    'display_preferences' => $owner->getRawOriginal('display_preferences'),
                    'display_revision' => $owner->display_revision,
                ])->syncOriginalAttributes(['display_preferences', 'display_revision']);
            });

            return $next;
        });
    }
}
