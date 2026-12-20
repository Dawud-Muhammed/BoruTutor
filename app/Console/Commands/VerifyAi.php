<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Translation\ResolveTranslation;
use App\Exceptions\AiFailure;
use App\Services\Ai\AiGateway;
use App\Services\Assistant\AssistantResponder;
use App\Services\Assistant\AssistantTools;
use App\Services\Translation\FixtureTranslations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class VerifyAi extends Command
{
    protected $signature = 'ai:verify';

    protected $description = 'Opt-in local verification with fictional inputs and a separate cost cap';

    public function handle(AiGateway $gateway, AssistantResponder $responder, ResolveTranslation $translations): int
    {
        if (! app()->isLocal() || config('ai.fake') || config('ai.live_tests') !== true || config('ai.live_test_cents') < 1) {
            $this->error('Live verification is disabled. See docs/ai.md.');

            return self::FAILURE;
        }
        // Only this CLI process can use the fictional guest. This does not turn on either web feature.
        $owner = '0'.substr(hash('sha256', (string) Str::uuid()), 1);
        $values = ['ai.assistant' => true, 'ai.translation' => true, 'ai.privacy.assistant' => true, 'ai.privacy.translation' => true,
            'ai.probe_owner' => $owner, 'ai.max_tool_calls' => 1, 'ai.max_input_tokens' => min(7500, config('ai.max_input_tokens')),
            'ai.max_output_tokens' => min(450, config('ai.max_output_tokens'))];
        $original = config()->getMany(array_keys($values));
        config($values);
        $source = null;
        try {
            if (! $gateway->available('translation') || ! $gateway->available('assistant')) {
                throw new AiFailure('unavailable');
            }
            $tools = new AssistantTools(null, 'en');
            try {
                $tools->execute('prepare_appearance', '{"appearance":"dark"}');
                throw new AiFailure('invalid');
            } catch (AiFailure $failure) {
                if ($failure->reason !== 'unsafe') {
                    throw $failure;
                }
            }
            $this->info('Guest mutation refused locally.');
            $context = [['role' => 'user', 'content' => 'I am a guest. Use the navigation tool to show where to create an account. Answer in one short sentence.']];
            $first = $responder->respond(null, $owner, 'navigation', 'en', '/', $context);
            if (! isset($first['tools']['navigation']) || ! in_array('/register', array_column($first['tools']['navigation']['links'], 'url'), true)) {
                throw new AiFailure('invalid');
            }
            $this->info('Received a screened reply with an authorized registration link.');
            $context[] = ['role' => 'assistant', 'content' => $first['text']];
            $context[] = ['role' => 'user', 'content' => 'Which steps do I need to finish that? Please answer in Amharic in one sentence.'];
            $second = $responder->respond(null, $owner, 'follow-up', 'am', '/', $context);
            if (! preg_match('/\p{Ethiopic}/u', $second['text']) || ! preg_match('/ስልክ|ሞባይል|መለያ|ምዝገባ|ማረጋገ|ኮድ/u', $second['text'])) {
                throw new AiFailure('invalid');
            }
            $this->info('Received an Amharic follow-up about registration.');
            $source = FixtureTranslations::createLiveSample();
            $fresh = $translations->execute($source->id, 'am', null, $owner, inline: true);
            $used = DB::table('ai_usage')->where('owner', $owner)->where('feature', 'translation');
            if ($fresh['status'] !== 'ready' || ! preg_match('/\p{Ethiopic}/u', (string) $fresh['text'])
                || $fresh !== $translations->execute($source->id, 'am', null, $owner, inline: true) || $used->count() !== 1) {
                throw new AiFailure('invalid');
            }
            $this->info('One structured translation produced two identical reads.');

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error('Verification failed ('.($error instanceof AiFailure ? $error->reason : 'unavailable').'). Check model access, rate configuration and caps.');

            return self::FAILURE;
        } finally {
            config($original);
            $source?->delete();
            $usage = DB::table('ai_usage')->where('owner', $owner);
            $this->line(sprintf('%d calls, %d input and %d output tokens, estimated USD %.6f including reservations.',
                $usage->count(), $usage->sum('input_tokens'), $usage->sum('output_tokens'), $usage->sum('cost_micros') / 1000000));
        }
    }
}
