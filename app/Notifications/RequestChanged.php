<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Queries\Requests\RequestAuthority;
use App\Services\Offers\TutorMatch;
use App\Services\Participation\Participation;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class RequestChanged extends Notification
{
    public function __construct(int $recipient, private readonly int $requestId, private readonly string $event, string $change, private readonly ?int $invitationId = null)
    {
        $this->id = Uuid::uuid5(Uuid::NAMESPACE_URL, "urn:borututor:requests:$change:$recipient")->toString();
    }

    public function current(User $user): bool
    {
        $request = TutoringRequest::find($this->requestId);
        if (! $request || ! Participation::member($user)) {
            return false;
        }
        $customer = $request->customer_id === $user->id;
        $related = $customer || DB::table('tutor_proposals')->where('request_id', $request->id)->where('tutor_id', $user->id)->exists()
            || DB::table('tutor_invitations')->where('request_id', $request->id)->where('tutor_id', $user->id)->exists();
        if (! $related || in_array($this->event, ['closed', 'withdrawn'], true)) {
            return $related;
        }
        if ($this->event === 'hired') {
            return DB::table('tutor_hires')->where('request_id', $request->id)
                ->where($customer ? 'customer_id' : 'tutor_id', $user->id)->exists();
        }
        if ($request->status !== 'open' || ! app(RequestAuthority::class)->current()->where('r.id', $request->id)->exists()) {
            return false;
        }
        if ($this->event === 'invited') {
            return DB::table('tutor_invitations')->where('id', $this->invitationId)
                ->where('request_id', $request->id)->where('tutor_id', $user->id)
                ->where('request_version', $request->revision)->where('status', 'pending')->exists()
                && app(TutorMatch::class)->can($request, $user);
        }

        return $customer || app(TutorMatch::class)->can($request, $user);
    }

    /** @return list<string> */
    public function via(): array
    {
        return ['database'];
    }

    public function databaseType(): string
    {
        return 'request.'.$this->event;
    }

    /** @return array{} */
    public function toDatabase(): array
    {
        return [];
    }
}
