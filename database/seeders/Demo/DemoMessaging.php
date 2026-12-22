<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Bookings\ReserveBooking;
use App\Actions\Bookings\SimulateCollection;
use App\Actions\Groups\ChangeGroupMembership;
use App\Actions\Messaging\MarkConversationRead;
use App\Actions\Messaging\OpenConversation;
use App\Actions\Messaging\SendMessage;
use App\Actions\Messaging\UploadAttachment;
use App\Actions\Notifications\UpdateNotificationPreferences;
use App\Jobs\DeliverNotification;
use App\Models\User;
use App\Notifications\MessageNew;
use App\Services\Access\AccessAudit;
use Database\Factories\LearningAttachmentFactory;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class DemoMessaging
{
    public function __construct(private OpenConversation $open, private SendMessage $send, private UploadAttachment $upload) {}

    /** @param array<string,User> $users */
    public function create(array $users, bool $preview): string
    {
        DemoEnvironment::credentialsPath();
        if (! DB::transactionLevel()) {
            throw new DomainException('Use the isolated demonstration launcher.');
        }
        if (DB::table('access_events')->where('action', 'demo.messaging')->exists()) {
            return 'Kept fictional conversations, read state, files and preferences.';
        }
        if ($preview) {
            return 'Would add private conversations and practice graphs to the isolated booking catalogue.';
        }

        $this->offers($users);
        $tutor = $users['hybrid'];
        $plans = new DemoBookingPlans($users, 'Motion and energy');
        $linked = $this->lesson($plans, $users['hana'], $tutor, 'Geometry revision', 'linked', 1, '16:30');
        $this->write($users['hana'], $linked, 'Can we start with similar triangles?');
        $this->write($tutor, $linked, 'Yes. Bring your ruler and try drawing a triangle with sides 3, 4 and 5 cm.');

        $family = $this->lesson($plans, $users['guardian'], $tutor, 'Family study plan', 'family', 4, '10:00');
        $this->write($users['guardian'], $family, 'Can we connect the algebra exercises to the physics homework?');
        $this->write($tutor, $family, 'We can plot distance against time and compare the gradients.');

        $old = $this->lesson(new DemoBookingPlans($users, 'Practice group'), $users['sami'], $tutor, 'Motion practice', 'group', 3, '10:30');
        $this->write($tutor, $old, 'Sketch the distance graph in your exercise book.', true);
        $group = DB::table('study_groups')->where('name', 'Practice group')->where('leader_id', $users['sami']->id)->sole();
        $member = DB::table('group_memberships')->where('study_group_id', $group->id)->where('user_id', $users['abel']->id)->sole();
        app(ChangeGroupMembership::class)->execute($users['sami'], $group->id, 'remove', $group->version, $member->id);

        $this->individuals($users);
        $circle = $this->lesson($plans, $users['sami'], $tutor, 'Physics study circle', 'group', 1, '12:00');
        $this->write($users['sami'], $circle, 'Which section of the graph shows the runner at rest?');
        $this->write($tutor, $circle, 'Look for a horizontal line. Compare your answer with this distance graph.', true);
        $this->write($users['liya'], $circle, 'The distance stays at 8 metres from 2 to 4 seconds.');
        $this->write($tutor, $circle, 'Exactly. How fast was the runner moving in the final two seconds?');
        app(AccessAudit::class)->record($users['owner'], 'demo.messaging', 'marketplace');

        return 'Added private teaching conversations, protected exercise graphs and fictional booking confirmations. No money moved.';
    }

    /** @param array<string,User> $users */
    private function offers(array $users): void
    {
        $request = DB::table('request_revisions')->where('title', 'Grade 10 Mathematics')->where('author_id', $users['hana']->id)->sole();
        $invite = DB::table('tutor_invitations')->where('request_id', $request->request_id)->where('tutor_id', $users['math-02']->id)->sole();
        $invitation = $this->open->execute($users['hana'], 'invitation', (string) $invite->id);
        $this->write($users['hana'], $invitation, 'Does Wednesday afternoon work for a first lesson on quadratic equations?');
        $this->write($users['math-02'], $invitation, 'Yes. Which method have you used in class?');
        foreach (['hybrid' => 'We can practise completing the square.', 'math-01' => 'I suggest sketching the graph to check each root.'] as $key => $text) {
            $proposal = DB::table('tutor_proposals')->where('request_id', $request->request_id)->where('tutor_id', $users[$key]->id)->sole();
            $thread = $this->open->execute($users['hana'], 'proposal', (string) $proposal->id);
            $this->write($users['hana'], $thread, 'How would we practise checking the roots?');
            $this->write($users[$key], $thread, $text);
        }
    }

    /** @param array<string,User> $users */
    private function individuals(array $users): void
    {
        foreach (['Free mathematics' => 'hana', 'Funded example' => 'ruth'] as $title => $key) {
            $booking = DB::table('bookings as b')->join('request_revisions as v', 'b.request_id', 'v.request_id')
                ->where('v.title', $title)->where('v.author_id', $users[$key]->id)->sole(['b.public_id']);
            $thread = $this->open->execute($users[$key], 'booking', $booking->public_id);
            $message = $this->write($users['hybrid'], $thread, 'እንኳን ደህና መጡ! Which exercise should we review first?');
            $recipient = $users[$key];
            $conversation = DB::table('conversations')->where('public_id', $thread)->sole();
            // Exercise the same delivery again when the queued copy runs.
            $notice = new MessageNew($recipient->id, $conversation->id, (int) $message);
            app()->call([new DeliverNotification($recipient->id, $notice), 'handle']);
            if ($key === 'ruth') {
                app(MarkConversationRead::class)->execute($recipient, $thread, $message);
                app(UpdateNotificationPreferences::class)->execute($recipient, 'marketplace', false);
            }
        }
    }

    private function lesson(DemoBookingPlans $plans, User $customer, User $tutor, string $title, string $kind, int $day, string $time): string
    {
        $request = $plans->accepted($title, $customer, $tutor, [[$day, $time]], $kind, 'confirmed');
        [$booking] = app(ReserveBooking::class)->execute($customer, $request, 1, [0], (string) Str::uuid());
        $attempt = DB::table('reservation_attempts as t')->join('bookings as b', 'b.id', 't.booking_id')
            ->where('b.public_id', $booking)->sole(['t.id']);
        if (app(SimulateCollection::class)->execute($attempt->id, 'demo-messaging-'.$title) !== 'confirmed') {
            throw new DomainException('The fictional confirmation could not be applied.');
        }

        return $this->open->execute($customer, 'booking', $booking);
    }

    private function write(User $actor, string $thread, string $body, bool $graph = false): string
    {
        $attachments = $graph ? [$this->upload->execute($actor, $thread, LearningAttachmentFactory::graph())['id']] : [];

        return $this->send->execute($actor, $thread, (string) Str::uuid(), $body, $attachments);
    }
}
