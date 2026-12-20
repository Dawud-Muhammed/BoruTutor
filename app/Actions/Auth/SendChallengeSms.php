<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Contracts\SmsSender;
use App\Enums\SmsDelivery;
use App\Models\AuthChallenge;
use App\Models\SmsOutbox;
use App\Support\Localization\Languages;
use App\Support\SecurityLog;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class SendChallengeSms
{
    public function __construct(private SmsSender $sender) {}

    public function execute(string $id): void
    {
        $message = SmsOutbox::query()->dispatchable()->find($id);
        if (! $message) {
            return;
        }

        $challenge = DB::transaction(fn () => $this->claim($message));
        if (! $challenge) {
            return;
        }

        try {
            $body = __('sms.'.$challenge->purpose->value, ['code' => $message->code], Languages::valid($message->locale) ?? Languages::DEFAULT);
            $result = $this->sender->send($id, $challenge->destination, $body);
        } catch (Throwable) {
            // A transport exception can contain the message or occur after capture.
            $result = SmsDelivery::Uncertain;
        }

        DB::transaction(static function () use ($message, $result, $challenge): void {
            SecurityLog::record('sms.'.$result->value, $challenge->user_id, $message->request_id);
            SmsOutbox::query()->whereKey($message->id)->where('status', 'sending')
                ->update(['status' => $result->value, 'code' => null]);
        });
    }

    private function claim(SmsOutbox $message): ?AuthChallenge
    {
        $challenge = AuthChallenge::lockForDelivery($message->challenge_id);
        if (! $challenge || ! SmsOutbox::query()->dispatchable()->whereKey($message->id)->update(['status' => 'sending'])) {
            return null;
        }

        if (! $challenge->canDeliverTo($challenge->user)
            || ! hash_equals($challenge->code_hash, $challenge->hashCode((string) $message->code))) {
            SmsOutbox::discardPending([$message->challenge_id]);
            SecurityLog::record('sms.suppressed', $challenge->user_id, $message->request_id);

            return null;
        }

        return $challenge;
    }
}
