<?php

declare(strict_types=1);

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ProtectMemberSession;
use App\Http\Middleware\ProtectPrivilegedAccess;
use App\Http\Middleware\ResolveLanguage;
use App\Support\Localization\ErrorResponse;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'locale']);
        $middleware->trimStrings(except: ['locale', 'appearance']);

        $middleware->appendToPriorityList(StartSession::class, ResolveLanguage::class);
        $middleware->web(append: [
            ResolveLanguage::class,
            ProtectMemberSession::class,
            ProtectPrivilegedAccess::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['body', 'file', 'attachments', 'operationId', 'message', 'requestId', 'code', 'recovery_code', 'credential', 'mobile', 'operation_id', 'google_ticket', 'accommodations', 'photo', 'fields', 'popular', 'reason', 'review', 'rate', 'amount', 'evidence', 'notes', 'feedback', 'headline', 'biography', 'qualifications', 'experience', 'introduction', 'availability', 'display_name', 'description', 'submission', 'objective', 'name', 'accommodation', 'learners', 'payer', 'customer', 'roster', 'membership_id', 'lat', 'lng', 'latitude', 'longitude', 'support', 'q', 'title', 'brief', 'private_support', 'source', 'source_version', 'target', 'days', 'sessions', 'start_date', 'terms', 'note', 'schedule', 'approach', 'clarification', 'invitation_note', 'passage', 'phone', 'lessons', 'arrangements', 'consent', 'conditions', 'policy', 'destination', 'grouping', 'frequency', 'start', 'end', 'per_person', 'unit']);
        $exceptions->report(function (QueryException $error): bool {
            Log::error('Database operation failed', [
                'state' => $error->getCode(),
                'request_id' => request()->attributes->get('request_id'),
            ]);

            return false;
        });
        $exceptions->render(fn (Throwable $error, Request $request) => ErrorResponse::render($error, $request));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
