<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\AiFailure;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiGateway;
use App\Services\Ai\UsageLedger;
use App\Services\Assistant\AssistantResponder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class VerifyAi extends Command
{
    protected $signature = 'ai:verify {--live : Send a fictional streamed question to OpenAI}';

    protected $description = 'Verify local OpenAI access against the shared verification budget';

    public function handle(AiAccess $access, AiGateway $gateway, AssistantResponder $responder): int
    {
        if (! $this->option('live') || ! $access->startProbe() || ! $gateway->available('assistant') || config('ai.translation') !== true) {
            $this->error('Requires --live, local verification mode, both features, a key and reviewed prices. See docs/ai.md.');

            return self::FAILURE;
        }
        $owner = '0'.substr(hash_hmac('sha256', 'verification-probe', config('app.key')), 1);
        $usage = DB::table('ai_usage')->where('mode', 'verification');
        $lastId = (int) (clone $usage)->max('id');
        try {
            $answer = $responder->respond(null, $owner, (string) Str::uuid(), 'en', '/', [
                ['role' => 'user', 'content' => 'What is BoruTutor? Please answer in one short sentence.'],
            ]);
            $row = (clone $usage)->where('owner', $owner)->where('id', '>', $lastId)->latest('id')->first();
            if (! $row || ! $row->input_tokens || ! $row->output_tokens || ! $row->deltas || ! str_contains($answer['text'], 'BoruTutor')) {
                throw new AiFailure('invalid');
            }
            $this->info('Screened streamed reply. Request fingerprint '.($row->request_ref ?? 'unavailable').'.');
            $this->line($answer['text']);

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error('Verification failed ('.($error instanceof AiFailure ? $error->reason : 'unavailable').').');

            return self::FAILURE;
        } finally {
            $this->line(sprintf('Shared verification totals: %d attempts, %d input and %d output tokens, estimated USD %.6f including reservations, USD %.6f available.',
                $usage->count(), $usage->sum('input_tokens'), $usage->sum('output_tokens'), $usage->sum('cost_micros') / 1000000,
                max(0, UsageLedger::verificationCap() - $usage->sum('cost_micros')) / 1000000));
        }
    }
}
