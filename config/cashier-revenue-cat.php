<?php

use PeterSowah\LaravelCashierRevenueCat\Http\Controllers\WebhookController;

return [

    /*
    |--------------------------------------------------------------------------
    | RevenueCat API Configuration
    |--------------------------------------------------------------------------
    |
    | Your RevenueCat secret API key (v2) and project identifier. Failed
    | requests that are safe to repeat are retried up to "retries" times,
    | honoring the Retry-After header returned on rate limited responses.
    |
    */

    'api' => [
        'key' => env('REVENUECAT_API_KEY'),
        'project_id' => env('REVENUECAT_PROJECT_ID'),
        'base_url' => env('REVENUECAT_API_BASE_URL', 'https://api.revenuecat.com'),
        'retries' => (int) env('REVENUECAT_MAX_RETRIES', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook Configuration
    |--------------------------------------------------------------------------
    |
    | RevenueCat sends the authorization header value you configure in the
    | dashboard with every webhook. Set the same value as the secret here
    | and incoming webhooks will be rejected unless the header matches.
    |
    */

    'webhook' => [
        'secret' => env('REVENUECAT_WEBHOOK_SECRET'),
        'path' => env('REVENUECAT_WEBHOOK_ENDPOINT', 'webhook/revenuecat'),
        'handler' => env('REVENUECAT_WEBHOOK_HANDLER', WebhookController::class),
        'middleware' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Configuration
    |--------------------------------------------------------------------------
    |
    | The tables used to store RevenueCat customers and subscriptions.
    |
    */

    'database' => [
        'customers_table' => env('REVENUECAT_DATABASE_CUSTOMERS_TABLE', 'customers'),
        'subscriptions_table' => env('REVENUECAT_DATABASE_SUBSCRIPTIONS_TABLE', 'subscriptions'),
    ],

];
