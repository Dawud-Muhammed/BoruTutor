<?php

declare(strict_types=1);

namespace App\Queries\Requests;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Dashboard counts use the same current roster and publication checks as the inbox. */
final readonly class RequestSummary
{
    public function __construct(private RequestAuthority $authority) {}

    /** @return array{drafts:int,open:int,incoming:int} */
    public function for(User $member): array
    {
        $incoming = DB::table('tutor_proposals')->select('request_id')->where('tutor_id', $member->id)->where('status', 'active')
            ->union(DB::table('tutor_invitations')->select('request_id')->where('tutor_id', $member->id)->where('status', 'pending'));
        $counts = $this->authority->current()
            ->leftJoinSub($incoming, 'inbox', 'inbox.request_id', 'r.id')
            ->whereIn('r.status', ['draft', 'open'])
            ->where(fn ($q) => $q->where('r.customer_id', $member->id)->orWhere('r.creator_id', $member->id)->orWhereNotNull('inbox.request_id'))
            ->selectRaw("count(*) FILTER (WHERE r.status='draft' AND r.creator_id=?) AS drafts,
                count(*) FILTER (WHERE r.status='open' AND r.customer_id=?) AS open,
                count(inbox.request_id) AS incoming", [$member->id, $member->id])->firstOrFail();

        return ['drafts' => $counts->drafts, 'open' => $counts->open, 'incoming' => $counts->incoming];
    }
}
