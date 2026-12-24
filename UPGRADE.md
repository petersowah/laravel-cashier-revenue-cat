# Upgrade Guide

## Upgrading To 2.0 From 1.x

### Minimum Changes

#### HTTP Client

The API client now uses Laravel's HTTP client. `RevenueCat::setClient()` has been removed; fake requests in your tests with `Http::fake()` instead.

#### Corrected API Endpoints

Several 1.x methods called endpoints that do not exist in the RevenueCat v2 API. They now call the correct endpoints and return v2 response shapes, which are `list` objects with an `items` key:

| Method | Now calls |
| --- | --- |
| `getCustomerEntitlements` | `GET /customers/{id}/active_entitlements` |
| `getCustomerHistory` | `GET /customers/{id}/events` |
| `getCustomerNonSubscriptions` | `GET /customers/{id}/purchases` |
| `updateCustomer` | `POST /customers/{id}/attributes` |
| `getOfferings` | `GET /offerings`. It now accepts an array of query parameters instead of an app user ID |
| `getUserSubscriptions` | Returns the customer's `active_entitlements.items` |

`getCustomerOffering` has been removed because the v2 API has no equivalent. Use `getCurrentOffering()` instead.

`createCustomer` now sends `id` instead of `app_user_id`, and accepts attributes as a `name => value` map.

#### Webhooks

RevenueCat does not sign webhooks. It sends the authorization header value configured in the dashboard. The HMAC `X-RevenueCat-Signature` check has been replaced by `VerifyWebhookAuthorization`, which compares the `Authorization` header with `REVENUECAT_WEBHOOK_SECRET`. Webhooks are now rejected when no secret is configured.

The published listener stub (`HandleRevenueCatWebhook`) and the `cashier-revenue-cat:publish-webhook-handler` command have been removed. Webhooks are now handled by `PeterSowah\LaravelCashierRevenueCat\Http\Controllers\WebhookController`, which syncs the `subscriptions` table and dispatches `SubscriptionCreated`, `SubscriptionUpdated`, `SubscriptionCanceled`, `SubscriptionExpired` and `WebhookHandled`. To handle more events, extend the controller as described in the README. `RevenueCatWebhookController` still exists as an alias.

The `SUBSCRIPTION_RESUMED`, `REFUND` and `SUBSCRIPTION_PERIOD_CHANGED` handlers have been removed, because RevenueCat never sends those event types.

The webhook route is now registered without the `web` middleware group. The `route_group`, `route_middleware`, `allowed_ips`, `tolerance` and `rate_limit` options have been replaced by `webhook.middleware`, an array of extra middleware. `webhook.endpoint` has been renamed to `webhook.path`. The `REVENUECAT_WEBHOOK_ENDPOINT` variable still applies.

#### Configuration

`api.base_url` (`REVENUECAT_API_BASE_URL`) is now used for every request, and 1.x ignored it. Make sure it is unset or set to `https://api.revenuecat.com` before upgrading, because your secret API key is sent to that host.


The unused `cache`, `logging`, `error_handling`, `currency`, `model` and `api.version` options have been removed. `api.retries` (`REVENUECAT_MAX_RETRIES`) now controls retries. Republish the configuration file if you published it before.

#### Database

Add the following columns to your `subscriptions` table, and make `store`, `price` and `currency` nullable:

```php
Schema::table('subscriptions', function (Blueprint $table) {
    $table->string('revenuecat_id')->nullable()->unique()->after('name');
    $table->string('store_subscription_id')->nullable()->unique()->after('revenuecat_id');
    $table->string('environment')->nullable()->after('store');
    $table->string('product_id')->nullable()->change();
    $table->string('store')->nullable()->change();
    $table->string('price')->nullable()->change();
    $table->string('currency', 3)->nullable()->change();
});
```

Existing subscription rows have no RevenueCat or store identifiers after this migration. The first webhook for each subscription links it to the existing row of the same billable with the same `product_id` and no identifiers, instead of creating a new row. To link rows ahead of time, set `store_subscription_id` to the subscription's original store transaction ID, which `RevenueCat::listCustomerSubscriptions($appUserId)` returns as `store_subscription_identifier`. Methods that call RevenueCat, such as `cancel()`, throw a `LogicException` for rows that are not linked yet.

The `status` column may now contain `billing_retry`, `incomplete` and `unknown`. If you roll back to 1.x, update those rows first, because the 1.x enum cannot read them.

#### Billable

`createAsRevenueCatCustomer()` now creates the customer in RevenueCat before storing it locally, and it throws `CustomerAlreadyCreated` if the model is already linked. Use `linkRevenueCatCustomer($appUserId)` to only store the local record.

The app user ID now comes from `revenueCatAppUserId()`, which returns the model's primary key by default.

`getEntitlements()` is now keyed by entitlement ID and only contains entitlements that have not expired. `hasEntitlement()` accepts an entitlement ID or a lookup key.

`getSubscriptionHistory()`, `getNonSubscriptions()`, `getOfferings()` and `getProducts()` now return the list items instead of the raw response.

#### Subscription Model

`Subscription::cancel()` now cancels the subscription in RevenueCat. `cancelNow()`, `pause()` and `resume()` have been removed because they only changed local state, which webhooks would then overwrite.

#### Removed Classes

`LaravelCashierRevenueCat` and its facade, `WebhookSignature`, `WebhookSignatureException`, `VerifyWebhookSignature`, `Contracts\WebhookPayload` and `Providers\RouteServiceProvider` have been removed. The `LaravelCashierRevenueCat` facade alias has been replaced by `RevenueCat`.
