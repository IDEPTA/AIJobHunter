<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Авторизовать импорт отдельным служебным токеном, не связанным с Telegram. */
class AuthenticateChatGpt
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('services.chatgpt.ingest_token');

        abort_if(strlen($token) < 32, 503, 'Vacancy import is not configured.');
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401, 'Invalid import token.');

        return $next($request);
    }
}
