<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Jobs\DeliverChallengeSms;
use App\Models\AuthChallenge;
use App\Models\SmsOutbox;
use App\Support\Localization\Languages;
use App\Support\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;
use Throwable;

final class QueueChallengeSms
{
    public function execute(AuthChallenge $challenge, #[SensitiveParameter] string $code): void
    {
        $message = new SmsOutbox;
        $message->challenge_id = $challenge->id;
        $message->code = $code;
        $message->locale = Languages::valid(app()->getLocale()) ?? Languages::DEFAULT;
        $message->request_id = request()->attributes->get('request_id') ?? Str::uuid()->toString();
        $message->save();

        $id = $message->id;
        $requestId = $message->request_id;
        DB::afterCommit(static function () use ($id, $requestId): void {
            try {
                DeliverChallengeSms::dispatch($id);
            } catch (Throwable) {
                // Registration already committed. sms:recover can still enqueue the pending row.
                SecurityLog::record('sms.dispatch_failed', requestId: $requestId);
            }
        });
    }
}
