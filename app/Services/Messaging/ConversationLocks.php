<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Services\Participation\Participation;
use Illuminate\Support\Facades\DB;
use LogicException;
use stdClass;

/** Take shared locks in business order before the exclusive conversation lock. */
final class ConversationLocks
{
    public static function hold(stdClass $source): void
    {
        if (! DB::transactionLevel()) {
            throw new LogicException('Conversation locks require an open transaction.');
        }
        $request = DB::table('tutoring_requests')->where('id', $source->request_id)->sharedLock()->firstOrFail();
        if (in_array($source->arrangement, ['family', 'linked'], true)) {
            // Guardian operations can change more than one roster and linked account.
            Participation::lockRelationships();
        }
        $requirements = DB::table('request_requirements')->where('revision_id', $source->roster);
        $users = $requirements->pluck('user_id')->push($request->creator_id, $source->customer_id, $source->tutor_id);
        DB::table('users')->whereIn('id', $users->unique())->orderBy('id')->sharedLock()->get('id');
        if ($source->study_group_id) {
            DB::table('study_groups')->where('id', $source->study_group_id)->sharedLock()->firstOrFail();
            DB::table('group_memberships')->where('study_group_id', $source->study_group_id)
                ->where('status', 'active')->whereIn('user_id', $users)->orderBy('id')->sharedLock()->get('id');
        }
        if ($source->family_roster_id) {
            DB::table('family_rosters')->where('id', $source->family_roster_id)->sharedLock()->firstOrFail();
        }
        if (in_array($source->arrangement, ['family', 'linked'], true)) {
            DB::table('guardian_links')->whereIn('id', $requirements->select('guardian_link_id'))
                ->orderBy('id')->sharedLock()->get('id');
        }
        $table = match ($source->source) {
            'booking' => 'bookings',
            'invitation' => 'tutor_invitations',
            'proposal' => 'tutor_proposals',
            default => throw new LogicException('Invalid conversation source.'),
        };
        DB::table($table)->where('id', $source->source_id)->sharedLock()->firstOrFail();
    }
}
