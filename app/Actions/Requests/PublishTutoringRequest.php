<?php

declare(strict_types=1);

namespace App\Actions\Requests;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Queries\Requests\RequestAuthority;
use App\Services\Offers\OfferBook;
use App\Services\Participation\Participation;
use App\Services\Requests\RequestEvents;
use App\Services\Requests\RequestRevision;
use App\Services\Requests\RequestTerms;
use Illuminate\Support\Facades\DB;

final readonly class PublishTutoringRequest
{
    public function __construct(private RequestAuthority $authority, private RequestRevision $revisions, private RequestTerms $rules,
        private OfferBook $book, private RequestEvents $events) {}

    public function execute(User $actor, string $publicId, int $version): TutoringRequest
    {
        return DB::transaction(function () use ($actor, $publicId, $version) {
            $record = TutoringRequest::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            $author = $actor->lockForAccountChange();
            abort_unless(Participation::member($author) && $record->creator_id === $author->id, 403);
            $this->authority->assertCurrent($record);
            if ($record->status === 'open' && $record->version === $version + 1 && $record->revision === $version) {
                return $record;
            }
            abort_unless($record->status === 'draft' && $record->version === $version, 409);
            $row = $this->revisions->latest($record);
            $terms = $this->rules->validate($this->revisions->input($row, null, $author->id), true);
            $this->revisions->checkNames($record, $terms);
            $record->version++;
            $record->published_at = now();
            $record->status = 'open';
            $record->save();
            $notify = [];
            if ($author->id !== $record->customer_id) {
                $notify[] = $record->customer_id;
            }
            if ($record->target_id) {
                $this->book->direct($record);
                $notify[] = $record->target_id;
            }
            $this->events->record($record, $author, 'published', $notify);

            return $record;
        }, 3);
    }
}
