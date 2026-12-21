<?php

declare(strict_types=1);

namespace App\Services\Participation;

use App\Models\ParticipationRevision;
use App\Queries\ParticipantAuthority;
use Illuminate\Support\Facades\DB;
use LogicException;

final readonly class SealedRoster
{
    public function __construct(private ParticipantAuthority $authority) {}

    /** Use the calling action's locked, authorized source. Inserting the header last seals every member and subject.
     * @param array<int,array{link:?int,grade:string,subjects:list<string>}> $people
     * @param array<string,mixed> $header */
    public function seal(array $people, array $header): ParticipationRevision
    {
        if (! DB::transactionLevel()) {
            throw new LogicException('A roster must be sealed within its source transaction.');
        }
        $id = (int) DB::scalar("SELECT nextval(pg_get_serial_sequence('participation_revisions','id'))");
        $rows = [];
        foreach ($people as $user => $details) {
            $rows[] = ['revision_id' => $id, 'user_id' => $user, 'guardian_link_id' => $details['link'], 'grade' => $details['grade']];
        }
        DB::table('participation_members')->insert($rows);
        $subjects = [];
        foreach (DB::table('participation_members')->where('revision_id', $id)->pluck('id', 'user_id') as $user => $member) {
            foreach ($people[$user]['subjects'] as $subject) {
                $subjects[] = ['member_id' => $member, 'subject' => $subject];
            }
        }
        DB::table('participation_subjects')->insert($subjects);
        DB::table('participation_revisions')->insert(['id' => $id] + $header);
        $result = ParticipationRevision::findOrFail($id);
        abort_unless($this->authority->current($result), 403);

        return $result;
    }
}
