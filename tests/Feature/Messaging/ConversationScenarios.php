<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Actions\Bookings\SimulateCollection;
use App\Actions\Groups\ChangeGroupMembership;
use App\Actions\Messaging\OpenConversation;
use App\Actions\Messaging\SendMessage;
use App\Actions\Offers\InviteTutor;
use App\Models\MemberProfile;
use App\Models\StudyGroup;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Policies\ConversationPolicy;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

trait ConversationScenarios
{
    private function invitation(TutoringRequest $request): string
    {
        return (string) app(InviteTutor::class)->execute($this->customer, $request, 1,
            MemberProfile::findOrFail($this->tutor->id)->public_id);
    }

    private function openFor(User $user, string $kind, string $id): string
    {
        return app(OpenConversation::class)->execute($user, $kind, $id);
    }

    private function confirmed(?TutoringRequest $request = null): string
    {
        $id = $this->reserve($request ?? $this->agreed());
        self::assertSame('confirmed', app(SimulateCollection::class)->execute($this->attempt($id)->id, 'synthetic-message-test'));

        return $id;
    }

    /** @return array{StudyGroup,User,User,string} */
    private function groupChat(): array
    {
        $this->customer = $this->participant('Sami', 'basic');
        $one = $this->participant('Abel', 'basic');
        $two = $this->participant('Liya', 'basic');
        $group = $this->team($this->customer, $one, $two);
        $booking = $this->confirmed($this->agreed(request: $this->forTeam($group)));
        $thread = $this->openFor($one, 'booking', $booking);

        return [$group, $one, $two, $thread];
    }

    private function removeLearner(StudyGroup $group, User $learner): void
    {
        $membership = DB::table('group_memberships')->where('study_group_id', $group->id)
            ->where('user_id', $learner->id)->where('status', 'active')->sole();
        app(ChangeGroupMembership::class)->execute($this->customer, $group->id, 'remove', $group->version, $membership->id);
    }

    private function postText(User $actor, string $thread, string $body = 'What time should I revise algebra?'): string
    {
        return app(SendMessage::class)->execute($actor, $thread, (string) Str::uuid(), $body);
    }

    private function blocked(Closure $action): void
    {
        try {
            $action();
            self::fail('A private record became accessible.');
        } catch (HttpExceptionInterface $exception) {
            self::assertSame(404, $exception->getStatusCode());
        }
    }

    private function inaccessible(User $actor, string $thread): void
    {
        $policy = app(ConversationPolicy::class);
        self::assertFalse($policy->visible($actor)->where('t.public_id', $thread)->exists());
        $this->blocked(fn () => $policy->lookup($actor, $thread));
        $this->blocked(fn () => $this->postText($actor, $thread));
    }
}
