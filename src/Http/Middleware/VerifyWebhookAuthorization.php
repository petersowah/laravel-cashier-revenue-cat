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
        $secret = (string) config('cashier-revenue-cat.webhook.secret');

        $authorization = (string) $request->header('Authorization');

        if ($secret === '' || (! hash_equals("Bearer {$secret}", $authorization) && ! hash_equals($secret, $authorization))) {
            throw new AccessDeniedHttpException('Invalid RevenueCat webhook authorization header.');
        }

        return $next($request);
    }
}
