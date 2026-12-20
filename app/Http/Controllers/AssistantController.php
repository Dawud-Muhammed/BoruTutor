<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Assistant\ConfirmAppearance;
use App\Actions\Assistant\SendAssistantMessage;
use App\Exceptions\AiFailure;
use App\Models\AssistantConversation;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiScope;
use App\Services\Assistant\AssistantHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final readonly class AssistantController
{
    public function __construct(private AiGateway $gateway) {}

    private function scope(Request $request): string
    {
        abort_unless(config('ai.assistant') === true, 404);

        return AiScope::check($request);
    }

    public function index(Request $request): JsonResponse
    {
        $rows = AssistantConversation::owned($this->scope($request), $request->user())->latest('updated_at')->limit(50)->get();

        return response()->json(['conversations' => $rows->map(static fn (AssistantConversation $row): array => ['id' => $row->id, 'title' => $row->title])]);
    }

    public function show(Request $request, string $conversation): JsonResponse
    {
        $thread = AssistantConversation::owned($this->scope($request), $request->user())->findOrFail($conversation);

        return response()->json(['messages' => AssistantHistory::messages($thread, $request->user(), app()->getLocale())]);
    }

    public function destroy(Request $request, string $conversation): Response
    {
        AssistantConversation::owned($this->scope($request), $request->user())->findOrFail($conversation)->delete();

        return response()->noContent();
    }

    public function clear(Request $request): Response
    {
        AssistantConversation::owned($this->scope($request), $request->user())->delete();

        return response()->noContent();
    }

    public function confirm(Request $request, string $proposal, ConfirmAppearance $confirm): JsonResponse
    {
        $owner = $this->scope($request);
        abort_unless($request->all() === [], 422);
        abort_unless($this->gateway->available('assistant'), 409);

        return response()->json(['preferences' => $confirm->execute($request->user(), $owner, $proposal)]);
    }

    public function dismiss(Request $request, string $proposal, ConfirmAppearance $confirm): Response
    {
        $owner = $this->scope($request);
        abort_unless($request->all() === [], 422);
        $confirm->dismiss($request->user(), $owner, $proposal);

        return response()->noContent();
    }

    /** @return array{conversation:?string,message:string,requestId:string,locale:string,page:string} */
    private static function validatedTurn(Request $request): array
    {
        $rules = [
            'message' => ['required', 'string', 'max:1200'],
            'conversation' => ['present', 'nullable', 'string', 'uuid'],
            'requestId' => ['required', 'string', 'uuid'],
            'locale' => ['required', 'string'],
            'page' => ['required', 'string', 'max:160'],
        ];
        $validator = Validator::make($request->all(), $rules);
        abort_if(array_diff_key($request->all(), $rules) || $validator->fails(), 422);
        $turn = $validator->validated();
        abort_unless($turn['locale'] === app()->getLocale(), 409);

        return [
            'conversation' => $turn['conversation'],
            'message' => $turn['message'],
            'requestId' => $turn['requestId'],
            'locale' => $turn['locale'],
            'page' => $turn['page'],
        ];
    }

    public function message(Request $request, SendAssistantMessage $send): StreamedResponse|JsonResponse
    {
        $owner = $this->scope($request);
        if (! $this->gateway->available('assistant')) {
            return response()->json(['reason' => 'unavailable'], 503);
        }
        $turn = self::validatedTurn($request);
        $actor = $request->user();
        $thread = $turn['conversation'] ? AssistantConversation::owned($owner, $actor)->findOrFail($turn['conversation']) : null;

        return response()->stream(static function () use ($owner, $actor, $turn, $thread, $send): void {
            $previous = ignore_user_abort(true);
            try {
                $result = $send->execute($actor, $owner, $thread, $turn, self::heartbeat(...));
                foreach ($result['deltas'] as $text) {
                    self::event(['type' => 'delta', 'text' => $text]);
                }
                self::event(['type' => 'done', 'conversation' => $result['conversation'], 'message' => $result['message']]);
            } catch (AiFailure $failure) {
                self::event(['type' => 'error', 'reason' => $failure->reason]);
            } catch (Throwable) {
                self::event(['type' => 'error', 'reason' => 'unavailable']);
            } finally {
                ignore_user_abort((bool) $previous);
            }
        }, 200, ['Content-Type' => 'application/x-ndjson; charset=utf-8', 'X-Accel-Buffering' => 'no']);
    }

    // Keep the connection observable without releasing unscreened provider text.
    private static function heartbeat(): void
    {
        if (PHP_SAPI !== 'cli') {
            echo "\n";
            self::flush();
            if (connection_aborted()) {
                throw new AiFailure('stopped');
            }
        }
    }

    /** @param array<string,mixed> $event */
    private static function event(array $event): void
    {
        echo json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
        if (PHP_SAPI !== 'cli') {
            self::flush();
        }
    }

    private static function flush(): void
    {
        if ((ob_get_status()['flags'] ?? 0) & PHP_OUTPUT_HANDLER_FLUSHABLE) {
            ob_flush();
        }
        flush();
    }
}
