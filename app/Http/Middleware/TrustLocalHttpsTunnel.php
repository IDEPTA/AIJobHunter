<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrustLocalHttpsTunnel
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $origin = (string) config('app.url');

        // Локальный туннель завершает TLS и может не передавать X-Forwarded-Proto.
        if (
            config('app.local_https_tunnel')
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && parse_url($origin, PHP_URL_SCHEME) === 'https'
            && $request->getHost() === parse_url($origin, PHP_URL_HOST)
        ) {
            $request->server->set('HTTPS', 'on');
            $request->server->set('SERVER_PORT', 443);
        }

        return $next($request);
    }
}
