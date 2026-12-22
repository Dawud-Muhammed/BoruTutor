<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Data\NoticeCategories;
use App\Jobs\SignalInbox;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdateNotificationPreferences
{
    public function execute(User $actor, string $category, bool $enabled): void
    {
        abort_unless(isset(NoticeCategories::OPTIONAL[$category]), 422);
        DB::transaction(function () use ($actor, $category, $enabled) {
            $user = $actor->lockForAccountChange();
            abort_if($user->isPrivileged() && ! $user->privilegedReady(), 403);
            DB::table('notification_preferences')->upsert([['user_id' => $actor->id, 'category' => $category, 'enabled' => $enabled]], ['user_id', 'category'], ['enabled']);
            SignalInbox::schedule($actor->id);
        }, 3);
    }
}
