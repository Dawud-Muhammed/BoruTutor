<?php

declare(strict_types=1);

namespace App\Actions\Requests;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Policies\TutoringRequestPolicy;
use App\Queries\Requests\RequestAuthority;
use App\Queries\Requests\RequestRosters;
use App\Queries\TutorEligibility;
use App\Services\Offers\OfferBook;
use App\Services\Participation\Participation;
use App\Services\Requests\RequestEvents;
use App\Services\Requests\RequestRevision;
use App\Services\Requests\RequestTerms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class SaveTutoringRequest
{
    public function __construct(private RequestTerms $rules, private RequestRosters $rosters, private RequestRevision $revisions,
        private TutoringRequestPolicy $policy, private RequestAuthority $authority, private TutorEligibility $eligibility,
        private OfferBook $book, private RequestEvents $events) {}

    /** @param array<string,mixed> $input */
    public function execute(User $actor, array $input, ?string $publicId = null, int $version = 0): TutoringRequest
    {
        return DB::transaction(function () use ($actor, $input, $publicId, $version) {
            $record = $publicId ? TutoringRequest::where('public_id', $publicId)->lockForUpdate()->firstOrFail() : null;
            $author = $actor->lockForAccountChange();
            abort_unless(Participation::member($author), 403);
            if ($record) {
                abort_unless($this->policy->edit($author, $record), 403);
            }
            $open = $record?->status === 'open';
            $data = $this->rules->validate($input, $open);
            ksort($data);
            $hash = hash_hmac('sha256', json_encode([$publicId, $version, $data], JSON_THROW_ON_ERROR), config('app.key'));
            $attempt = DB::table('request_revisions')->where('author_id', $author->id)->where('operation_id', $data['operation_id'])->first();
            if ($attempt) {
                abort_unless(hash_equals($attempt->fingerprint, $hash), 409);
                $retry = TutoringRequest::whereKey($attempt->request_id)->firstOrFail();
                abort_unless($this->policy->edit($author, $retry) && $retry->revision === $attempt->revision, 409);
                $this->authority->assertCurrent($retry, false);

                return $retry;
            }
            abort_unless(($record->version ?? 0) === $version, 409);
            $creator = $record ? User::findOrFail($record->creator_id) : $author;
            if ($record) {
                $this->authority->assertCurrent($record);
                $prior = $this->revisions->input($this->revisions->latest($record), null, $author->id);
                abort_if($prior['kind'] !== $data['kind'] || $prior['source'] !== $data['source'], 409);
            }
            $roster = $this->rosters->resolve($creator, $data);
            $target = $data['target'] ? $this->eligibility->discoverable()->where('public_id', $data['target'])->firstOrFail()->user_id : null;
            $conflicts = [$creator->id, $roster['payer'], $roster['customer'], ...array_column($roster['people'], 'user_id')];
            abort_if(in_array($target, $conflicts, true), 403);
            if (! $record) {
                $record = new TutoringRequest;
                $record->creator_id = $creator->id;
                $record->customer_id = $roster['customer'];
                $record->payer_id = $roster['payer'];
                $record->target_id = $target;
                $record->public_id = (string) Str::uuid();
                $record->status = 'draft';
                $record->revision = 0;
            }
            abort_if($record->target_id !== $target || $record->customer_id !== $roster['customer'] || $record->payer_id !== $roster['payer'], 409);
            $record->revision++;
            $record->version = $version + 1;
            $record->save();
            $this->revisions->store($record, $author, $data, $roster['people'], $hash);
            $this->authority->assertCurrent($record);
            $notify = [];
            if ($open) {
                $this->revisions->checkNames($record, $data);
                $notify = $this->book->recipients($record);
                $this->book->revise($record);
            }
            $this->events->record($record, $author, $open ? 'revised' : ($publicId ? 'edited' : 'created'), $notify);

            return $record;
        }, 3);
    }
}
