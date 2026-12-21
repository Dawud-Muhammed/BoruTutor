<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Queries\Agreements\AgreementList;
use App\Services\Participation\Participation;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class AgreementChanged extends Notification
{
    public function __construct(int $recipient, private readonly int $requestId, private readonly string $operation, int $event)
    {
        $this->id = Uuid::uuid5(Uuid::NAMESPACE_URL, "urn:borututor:agreement:$event:$recipient")->toString();
    }

    public function current(User $user): bool
    {
        if (! Participation::member($user)) {
            return false;
        }
        $hire = DB::table('tutor_hires')->where('request_id', $this->requestId)->first();
        if (! $hire || ! in_array($user->id, [$hire->customer_id, $hire->tutor_id], true)) {
            return false;
        }

        // A generic access-change warning remains appropriate when the original roster is no longer valid.
        return $this->operation === 'access' || app(AgreementList::class)->rows($user)->where('r.id', $this->requestId)->exists();
    }

    /** @return list<string> */
    public function via(): array
    {
        return ['database'];
    }

    public function databaseType(): string
    {
        return 'agreement.'.$this->operation;
    }

    /** @return array{} */
    public function toDatabase(): array
    {
        return [];
    }
}
