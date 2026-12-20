<?php

declare(strict_types=1);

namespace Tests\Browser;

use App\Actions\Notifications\NotifyPhotoChange;
use App\Enums\AccountCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReplayNotificationTest extends TestCase
{
    public function test_requeue_the_fictional_members_first_committed_photo_event(): void
    {
        $id = getenv('BROWSER_REPLAY_MEMBER');
        $this->assertTrue(is_string($id) && ctype_digit($id));
        DB::transaction(function () use ($id): void {
            $user = User::query()->where('category', AccountCategory::Member)
                ->where('name', 'Demo Member')->lockForUpdate()->findOrFail($id);
            $this->assertSame(1, $user->photo_revision);
            $this->assertSame('photo.updated', $user->notifications()->sole()->type);
            app(NotifyPhotoChange::class)->handle($user, $user->photo_revision, false);
        });
    }
}
