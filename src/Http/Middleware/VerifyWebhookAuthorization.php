<?php

namespace PeterSowah\LaravelCashierRevenueCat\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class VerifyWebhookAuthorization
{
    public function handle(Request $request, Closure $next): Response
    {
        static::verify($request);

        return $next($request);
    }

    public static function verify(Request $request): void
    {
        if (! static::isValid($request)) {
            throw new AccessDeniedHttpException('Invalid RevenueCat webhook authorization header.');
        }
    }

    public static function isValid(Request $request): bool
    {
        $secret = (string) config('cashier-revenue-cat.webhook.secret');

        if ($secret === '') {
            return false;
        }

        $authorization = (string) $request->header('Authorization');

        return hash_equals("Bearer {$secret}", $authorization) || hash_equals($secret, $authorization);
    }
}
