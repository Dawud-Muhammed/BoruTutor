<?php

declare(strict_types=1);

namespace App\Support\Localization;

use App\Queries\Branding;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ErrorResponse
{
    public static function render(Throwable $error, Request $request): ?Response
    {
        $json = $request->expectsJson() || $request->is('api/*');
        if ($json && $error instanceof ValidationException && ! $error->response) {
            $errors = $error->errors();
            if ($error instanceof InvalidPasskeyException) {
                // The library can mix localized failures with untranslated exceptions.
                $errors['credential'] = [$request->routeIs('passkey.store')
                    ? __('Unable to register passkey. Please try again.')
                    : __('Unable to verify passkey. Please try again.')];
            }

            return response()->json(['message' => array_values($errors)[0][0] ?? __('errors.invalid'), 'errors' => $errors], $error->status);
        }
        $status = match (true) {
            $error instanceof HttpExceptionInterface => $error->getStatusCode(),
            $error instanceof QueryException => 503,
            $error instanceof AuthenticationException => $json ? 401 : null,
            $error instanceof ValidationException,
            $error instanceof HttpResponseException => null,
            default => 500,
        };
        if ($status === null) {
            return null;
        }
        $key = match ($status) {
            401 => 'login',
            403 => 'denied',
            404 => 'missing',
            409 => 'conflict',
            419 => 'expired',
            422 => 'invalid',
            429 => 'limited',
            503 => 'unavailable',
            default => $status >= 500 ? 'unexpected' : 'bad',
        };
        $headers = $error instanceof HttpExceptionInterface ? $error->getHeaders() : [];
        $headers['Cache-Control'] = 'private, no-store';
        $headers['Referrer-Policy'] = 'no-referrer';
        try {
            $locale = Languages::valid($request->attributes->get('locale')) ?? Languages::guest($request);
            $headers['Content-Language'] = $locale;
            $reference = $request->attributes->get('request_id');
            $reference = is_string($reference) && Str::isUuid($reference) ? $reference : null;
            $messages = Languages::group('errors', $locale);
            if (! isset($messages[$key], $messages[$key.'Hint'], $messages['home'], $messages['reference'])) {
                throw new \RuntimeException('Incomplete error catalog.');
            }
            $message = $messages[$key];
            $hint = $messages[$key.'Hint'];
            if ($json) {
                return response()->json(['message' => $message, 'hint' => $hint, 'reference' => $reference], $status, $headers);
            }

            $preferences = $request->attributes->get('preferences');

            $branding = $status < 500 ? rescue(fn () => app(Branding::class)->publicRelease($locale, true)['branding'], report: false) : null;

            return response()->view('errors.localized', compact('branding', 'preferences', 'status', 'locale', 'message', 'hint', 'reference', 'messages'), $status, $headers);
        } catch (Throwable) {
            // Last resort when translation files, views or storage are unavailable.
            return $json
                ? new JsonResponse(['message' => (string) $status], $status, $headers)
                : new Response((string) $status, $status, $headers);
        }
    }
}
