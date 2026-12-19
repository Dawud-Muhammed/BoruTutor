<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Sms\SmsCatcherSender;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\Response;

final class ProtectSmsCatcher
{
    /** @param Closure(Request):Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! SmsCatcherSender::enabled()
            || ! in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            || ! in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)
            || $request->headers->has('Forwarded')
            || $request->headers->has('X-Forwarded-For')) {
            return response('', 404);
        }

        if ($request->getUser() !== 'developer'
            || ! hash_equals(Config::string('sms-catcher.password_digest'), hash('sha256', (string) $request->getPassword()))) {
            return response('', 401, ['WWW-Authenticate' => 'Basic realm="BoruTutor SMS Catcher"']);
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; connect-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");

        return $response;
    }
}
