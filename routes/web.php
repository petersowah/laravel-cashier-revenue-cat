<?php

use Illuminate\Support\Facades\Route;
use PeterSowah\LaravelCashierRevenueCat\Http\Controllers\WebhookController;
use PeterSowah\LaravelCashierRevenueCat\Http\Middleware\VerifyWebhookAuthorization;

Route::post(config('cashier-revenue-cat.webhook.path', 'revenuecat/webhook'), config('cashier-revenue-cat.webhook.handler', WebhookController::class))
    ->middleware([VerifyWebhookAuthorization::class, ...(array) config('cashier-revenue-cat.webhook.middleware', [])])
    ->name('cashier-revenue-cat.webhook');
