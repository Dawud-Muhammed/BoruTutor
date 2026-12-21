<?php

declare(strict_types=1);

namespace App\Actions\Requests;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Policies\TutoringRequestPolicy;
use App\Queries\Requests\RequestAuthority;
use App\Services\Offers\OfferBook;
use App\Services\Requests\RequestEvents;
use Illuminate\Support\Facades\DB;

final readonly class CloseTutoringRequest
{
    public function __construct(private RequestAuthority $authority, private TutoringRequestPolicy $policy, private OfferBook $book, private RequestEvents $events) {}

    public function execute(User $actor, string $publicId, int $version, string $status): TutoringRequest
    {
        return DB::transaction(function () use ($actor, $publicId, $version, $status) {
            $record = TutoringRequest::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            $author = $actor->lockForAccountChange();
            abort_unless($this->policy->manage($author, $record), 403);
            $this->authority->assertCurrent($record);
            abort_unless(in_array($status, ['closed', 'withdrawn'], true), 422);
            if ($record->status === $status && $record->version === $version + 1) {
                return $record;
            }
            abort_unless($this->policy->edit($author, $record) && $record->version === $version, 409);
            abort_if($record->status === 'draft' && $status !== 'withdrawn', 409);
            $notify = $this->book->recipients($record);
            $this->book->close($record);
            $record->status = $status;
            $record->version++;
            $record->save();
            $this->events->record($record, $author, $status, $notify);

            return $record;
        }, 3);
    }
}
