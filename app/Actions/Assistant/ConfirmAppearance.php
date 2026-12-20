<?php

declare(strict_types=1);

namespace App\Actions\Assistant;

use App\Actions\Preferences\UpdateDisplayPreferences;
use App\Models\AssistantConversation;
use App\Models\AssistantExecution;
use App\Models\AssistantMessage;
use App\Models\User;
use App\Services\Ai\AiScope;
use App\Services\Assistant\DisplayProposal;
use Illuminate\Support\Facades\DB;

final readonly class ConfirmAppearance
{
    public function __construct(private UpdateDisplayPreferences $preferences) {}

    /** @return array<string,bool|string|int> */
    public function execute(User $actor, string $owner, string $proposal): array
    {
        return DB::transaction(function () use ($actor, $owner, $proposal): array {
            $member = $actor->lockForAccountChange();
            $execution = self::pending($member, $owner, $proposal);
            abort_unless($execution->confirmable($member), 409);

            $execution->executed_at = now();
            $execution->save();

            return $this->preferences->execute($actor, DisplayProposal::changes($execution->appearance));
        });
    }

    public function dismiss(User $actor, string $owner, string $proposal): void
    {
        DB::transaction(static function () use ($actor, $owner, $proposal): void {
            $execution = self::pending($actor->lockForAccountChange(), $owner, $proposal);
            if ($execution->expires_at?->isFuture()) {
                $execution->expires_at = now();
                $execution->save();
            }
        });
    }

    private static function pending(User $member, string $owner, string $proposal): AssistantExecution
    {
        abort_unless(hash_equals(AiScope::forActor($member), $owner), 409);
        $messages = AssistantMessage::whereIn('conversation_id', AssistantConversation::owned($owner, $member)->select('id'));
        $execution = AssistantExecution::whereIn('message_id', $messages->select('id'))
            ->where('tool', 'prepare_appearance')->lockForUpdate()->findOrFail($proposal);
        abort_if($execution->executed_at !== null, 409);

        return $execution;
    }
}
