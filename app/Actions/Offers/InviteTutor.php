<?php

declare(strict_types=1);

namespace App\Actions\Offers;

use App\Models\MemberProfile;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Services\Offers\OfferBook;
use App\Services\Offers\TutorMatch;
use App\Services\Requests\RequestEvents;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final readonly class InviteTutor
{
    public function __construct(private OfferBook $book, private TutorMatch $match, private RequestEvents $events) {}

    public function execute(User $customer, TutoringRequest $request, int $revision, string $publicIdTutor, ?string $note = null): int
    {
        return DB::transaction(function () use ($customer, $request, $revision, $publicIdTutor, $note): int {
            $r = $this->book->lock($customer, $request, $revision, true);
            abort_if($r->target_id !== null, 409);
            $tutor = MemberProfile::where('public_id', $publicIdTutor)->firstOrFail()->user_id;
            $this->match->assertEligible($r, $tutor);
            $key = ['request_id' => $r->id, 'tutor_id' => $tutor];
            $existing = DB::table('tutor_invitations')->where($key)->whereIn('status', ['pending', 'accepted'])->first();
            if ($existing) {
                return $existing->id;
            }
            $id = DB::table('tutor_invitations')->insertGetId($key + [
                'request_version' => $revision, 'proposal_id' => $this->book->invitationProposal($r, $tutor), 'note' => $note ? Crypt::encryptString($note) : null,
            ]);
            $this->events->record($r, $customer, 'invited', [$tutor], $id, $revision);

            return $id;
        }, 3);
    }
}
