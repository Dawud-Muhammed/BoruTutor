<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Notifications\NotifyPhotoChange;
use App\Enums\AccountCategory;
use App\Jobs\DeliverNotification;
use App\Models\User;
use App\Notifications\ProfilePhotoChanged;
use App\Support\Localization\Languages;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

final class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function recipient(User $user): void
    {
        $this->actingAs($user)->withHeader('X-Inbox-Scope', (string) $user->id);
    }

    private function deliver(User $user, int $revision, bool $removed = false): string
    {
        $notice = new ProfilePhotoChanged($user->id, $revision, $removed);
        (new DeliverNotification($user->id, $notice))->handle();

        return $notice->id;
    }

    public function test_database_queue_rolls_back_with_event_and_replaying_a_committed_notice_is_safe(): void
    {
        $user = User::factory()->create();
        $notify = app(NotifyPhotoChange::class);
        DB::beginTransaction();
        try {
            $notify->handle($user, 1, false);
            $this->assertDatabaseCount('jobs', 1);
            $this->assertDatabaseCount('notifications', 0);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('jobs', 0);

        DB::transaction(fn () => $notify->handle($user, 1, false));
        $this->assertDatabaseCount('notifications', 0);
        $queue = Queue::connection('database');
        $payload = DB::table('jobs')->value('payload');
        $this->assertStringNotContainsString($user->mobile, $payload);
        $this->assertStringNotContainsString('photo.updated', $payload);
        $queue->pop()->fire();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $user->id, 'type' => 'photo.updated']);
        $user->notifications()->sole()->markAsRead();
        $queue->pushRaw($payload);
        $queue->pop()->fire();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_same_second_events_keep_microsecond_order_when_the_first_job_runs_last(): void
    {
        $user = User::factory()->create();
        $notify = app(NotifyPhotoChange::class);
        $first = CarbonImmutable::parse('2026-12-22T08:00:00.123401Z');
        $second = $first->addMicrosecond();

        $this->travelTo($first);
        DB::transaction(fn () => $notify->handle($user, 1, false));
        $this->travelTo($second);
        DB::transaction(fn () => $notify->handle($user, 2, true));

        $queue = Queue::connection('database');
        $delayed = $queue->pop();
        $queue->pop()->fire();
        $this->travel(30)->seconds();
        $delayed->fire();

        $this->recipient($user);
        $this->getJson('/notifications/preview')->assertOk()
            ->assertJsonPath('items.0.title', 'inboxPhotoRemoved')->assertJsonPath('items.0.time', $second->toISOString())
            ->assertJsonPath('items.1.title', 'inboxPhotoUpdated')->assertJsonPath('items.1.time', $first->toISOString());
        $this->get('/notifications')->assertOk()->assertInertia(fn ($page) => $page
            ->where('inbox.data.0.title', 'inboxPhotoRemoved')->where('inbox.data.1.title', 'inboxPhotoUpdated'));
    }

    public function test_failed_enqueue_rolls_back_the_originating_change(): void
    {
        $user = User::factory()->create();
        Event::listen(JobQueueing::class, static fn () => throw new RuntimeException('Queue unavailable'));
        try {
            DB::transaction(function () use ($user): void {
                DB::table('users')->where('id', $user->id)->increment('photo_revision');
                app(NotifyPhotoChange::class)->handle($user, 1, false);
            });
            $this->fail('Expected queue failure.');
        } catch (RuntimeException $failure) {
            $this->assertSame('Queue unavailable', $failure->getMessage());
        }
        $this->assertSame(0, $user->refresh()->photo_revision);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_worker_interruption_rolls_back_delivery_and_retry_delivers_exactly_once(): void
    {
        $user = User::factory()->create();
        $fail = true;
        Event::listen(NotificationSent::class, static function () use (&$fail): void {
            if ($fail) {
                throw new RuntimeException('Interrupted delivery');
            }
        });
        try {
            $this->deliver($user, 2, true);
            $this->fail('Expected simulated worker interruption.');
        } catch (RuntimeException $error) {
            $this->assertSame('Interrupted delivery', $error->getMessage());
        }
        $this->assertDatabaseCount('notifications', 0);
        $fail = false;
        $this->deliver($user, 2, true);
        $this->deliver($user, 2, true);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['type' => 'photo.removed', 'read_at' => null]);
    }

    public function test_history_and_previews_return_only_safe_event_keys_dates_and_read_state(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 17) as $revision) {
            $this->travel(1)->seconds();
            $this->deliver($user, $revision, $revision === 17);
        }

        $this->recipient($user);
        $preview = $this->getJson('/notifications/preview')->assertOk()->assertJsonCount(4, 'items')
            ->assertJsonPath('unreadCount', 17)->assertJsonPath('items.0.title', 'inboxPhotoRemoved')
            ->assertJsonPath('items.1.title', 'inboxPhotoUpdated');
        $this->assertStringContainsString('no-store', $preview->headers->get('Cache-Control'));
        $this->assertSame(['id', 'title', 'read', 'time'], array_keys($preview->json('items.0')));
        foreach ([$user->name, $user->mobile, $user->email, 'notifiable_id', 'photo_uuid', 'url'] as $private) {
            $this->assertStringNotContainsString($private, $preview->getContent());
        }
        $this->get('/notifications')->assertOk()->assertInertia(fn ($page) => $page->has('inbox.data', 15)
            ->where('inbox.total', 17)->where('inbox.page', 1)->where('inbox.last', 2)->where('unreadCount', 17));
        $this->get('/notifications?page=2')->assertOk()->assertInertia(fn ($page) => $page->has('inbox.data', 2)->where('inbox.page', 2));
        $this->get('/notifications?page[]=2')->assertUnprocessable();
        $this->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->where('unreadCount', 17)->missing('inbox'));

        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $user->forceFill(['locale' => $locale])->save();
            $this->get('/notifications')->assertOk()->assertInertia(fn ($page) => $page
                ->where('messages.inboxPhotoRemoved', __('notifications.inboxPhotoRemoved', [], $locale))
                ->where('inbox.data.0.title', 'inboxPhotoRemoved'));
        }
    }

    public function test_members_staff_and_owners_can_read_only_their_own_notifications(): void
    {
        $this->getJson('/notifications/preview')->assertUnauthorized();
        $this->get('/notifications')->assertRedirectToRoute('login');
        $member = User::factory()->create();
        $target = $this->deliver($member, 1);
        $this->recipient($member);
        $this->getJson('/notifications/preview')->assertOk()->assertJsonPath('unreadCount', 1);
        foreach ([AccountCategory::Member, AccountCategory::Staff, AccountCategory::Owner] as $category) {
            $other = User::factory()->withTwoFactor()->create(['category' => $category]);
            $id = $this->deliver($other, 1);
            $this->assertNotSame($target, $id);
            $this->deliver($other, 2, true);
            $this->recipient($other);
            $this->getJson('/notifications/preview')->assertJsonPath('unreadCount', 2)->assertDontSee($target);
            $this->get('/notifications')->assertOk()->assertDontSee($target);
            $this->patchJson('/notifications/'.$target.'/read')->assertNotFound();
            $this->patchJson('/notifications/'.$id.'/read')->assertOk()->assertJsonPath('unreadCount', 1);
            $first = $other->notifications()->findOrFail($id)->read_at;
            $this->travel(1)->minutes();
            $this->patchJson('/notifications/'.$id.'/read')->assertJsonPath('unreadCount', 1);
            $this->assertEquals($first, $other->notifications()->findOrFail($id)->read_at);
            $boundary = $this->getJson('/notifications/preview')->assertOk()->json('through');
            $this->patchJson('/notifications/read', ['through' => $boundary])->assertOk()->assertJsonPath('unreadCount', 0);
            $this->assertSame(1, $member->unreadNotifications()->count());
        }
    }

    public function test_suspended_unenrolled_and_deleted_accounts_cannot_receive_or_open_notices(): void
    {
        $user = User::factory()->create();
        $this->recipient($user);
        $id = $this->deliver($user, 1);
        $user->forceFill(['suspended_at' => now()])->save();
        $this->deliver($user, 2);
        $this->patchJson('/notifications/'.$id.'/read')->assertForbidden();
        $this->recipient($user);
        $this->getJson('/settings/profile')->assertForbidden();
        $this->assertSame(1, $user->unreadNotifications()->count());
        $user->delete();
        $this->deliver($user, 3);
        $this->assertDatabaseCount('notifications', 0);
        $staff = User::factory()->create(['category' => AccountCategory::Staff]);
        $this->recipient($staff);
        $this->getJson('/notifications/preview')->assertForbidden();
        $this->deliver($staff, 1);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_a_tab_from_a_different_login_cannot_read_or_mark_the_current_inbox(): void
    {
        $user = User::factory()->create();
        $this->deliver($user, 1);
        $this->actingAs($user)->withHeader('X-Inbox-Scope', 'wrong');
        $this->getJson('/notifications/preview')->assertConflict();
        $this->patchJson('/notifications/read')->assertConflict();
        $this->assertSame(1, $user->unreadNotifications()->count());
    }
}
