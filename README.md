# Laravel Cashier RevenueCat

[![Latest Version on Packagist](https://img.shields.io/packagist/v/petersowah/laravel-cashier-revenue-cat.svg?style=flat-square)](https://packagist.org/packages/petersowah/laravel-cashier-revenue-cat)
[![Total Downloads](https://img.shields.io/packagist/dt/petersowah/laravel-cashier-revenue-cat.svg?style=flat-square)](https://packagist.org/packages/petersowah/laravel-cashier-revenue-cat)

- [Introduction](#introduction)
- [Requirements](#requirements)
- [Upgrading](#upgrading)
- [Installation](#installation)
- [Configuration](#configuration)
    - [Billable Model](#billable-model)
    - [API Keys](#api-keys)
    - [Identifying Customers](#identifying-customers)
- [Customers](#customers)
- [Entitlements](#entitlements)
- [Subscriptions](#subscriptions)
    - [Checking Subscription Status](#checking-subscription-status)
    - [Managing Subscriptions](#managing-subscriptions)
- [Purchases, Events & Invoices](#purchases-events--invoices)
- [Offerings](#offerings)
- [Virtual Currencies](#virtual-currencies)
- [Handling Webhooks](#handling-webhooks)
    - [Webhook Events](#webhook-events)
    - [Defining Webhook Event Handlers](#defining-webhook-event-handlers)
- [Using the API Directly](#using-the-api-directly)
    - [Pagination](#pagination)
    - [Errors & Retries](#errors--retries)
- [Testing](#testing)

<a name="introduction"></a>
## Introduction

Laravel Cashier RevenueCat provides an expressive, fluent interface to [RevenueCat's](https://www.revenuecat.com) REST API v2 and webhooks. It keeps a local copy of your users' App Store, Play Store, Stripe and Web Billing subscriptions in sync, and lets you check entitlements, grant promotional access, issue refunds and manage virtual currencies from your Laravel application.

<a name="requirements"></a>
## Requirements

- PHP 8.1+
- Laravel 10, 11, 12 or 13
- A RevenueCat project with a v2 secret API key

<a name="upgrading"></a>
## Upgrading

Version 2.0 contains breaking changes. Please review the [upgrade guide](UPGRADE.md) before upgrading from 1.x.

<a name="installation"></a>
## Installation

Install the package with Composer:

```shell
composer require petersowah/laravel-cashier-revenue-cat
```

Publish and run the migrations, which add `customers` and `subscriptions` tables:

```shell
php artisan vendor:publish --tag="cashier-revenue-cat-migrations"
php artisan migrate
```

Optionally, publish the configuration file:

```shell
php artisan vendor:publish --tag="cashier-revenue-cat-config"
```

<a name="configuration"></a>
## Configuration

<a name="billable-model"></a>
### Billable Model

Add the `Billable` trait to your billable model, typically `App\Models\User`:

```php
use PeterSowah\LaravelCashierRevenueCat\Concerns\Billable;

class User extends Authenticatable
{
    use Billable;
}
```

You may swap the models Cashier uses by extending them and informing Cashier in the `boot` method of your `AppServiceProvider`:

```php
use App\Models\RevenueCat\Customer;
use App\Models\RevenueCat\Subscription;
use PeterSowah\LaravelCashierRevenueCat\Cashier;

public function boot(): void
{
    Cashier::useCustomerModel(Customer::class);
    Cashier::useSubscriptionModel(Subscription::class);
}
```

Custom models must extend `PeterSowah\LaravelCashierRevenueCat\Models\Customer` and `PeterSowah\LaravelCashierRevenueCat\Models\Subscription`.

<a name="api-keys"></a>
### API Keys

Create a **v2 secret API key** in your RevenueCat project settings and add it, along with your project ID, to your `.env` file:

```ini
REVENUECAT_API_KEY=sk_...
REVENUECAT_PROJECT_ID=proj1ab2c3d4
REVENUECAT_WEBHOOK_SECRET=a-long-random-string
```

<a name="identifying-customers"></a>
### Identifying Customers

RevenueCat identifies customers by their *App User ID*. By default, Cashier uses your model's primary key. Override `revenueCatAppUserId` to use something else, and configure your mobile SDK with the same value:

```php
public function revenueCatAppUserId(): string
{
    return (string) $this->uuid;
}
```

```swift
Purchases.configure(withAPIKey: "appl_...", appUserID: user.uuid)
```

<a name="customers"></a>
## Customers

Create the customer in RevenueCat and link it locally:

```php
$user->createAsRevenueCatCustomer(['$email' => $user->email]);
```

If the customer may already exist in RevenueCat because your app created it through the SDK, use `createOrGetRevenueCatCustomer`, or link it without calling the API:

```php
$user->createOrGetRevenueCatCustomer();

$user->linkRevenueCatCustomer($appUserId);
```

Working with the customer:

```php
$user->revenueCatId();
$user->hasRevenueCatId();

$user->asRevenueCatCustomer();
$user->asRevenueCatCustomer(expand: ['attributes']);

$user->revenueCatAttributes();
$user->updateRevenueCatAttributes(['$displayName' => 'Taylor', 'plan_source' => 'web']);

$user->transferRevenueCatCustomerTo('other-app-user-id');
$user->deleteAsRevenueCatCustomer();
```

<a name="entitlements"></a>
## Entitlements

Entitlements may be referenced by their RevenueCat ID (`entl...`) or by their lookup key:

```php
if ($user->hasEntitlement('premium')) {
    // ...
}

$user->entitlements();
$user->getEntitlement('premium');
```

Grant and revoke promotional entitlements:

```php
$user->grantEntitlement('premium', now()->addMonth());

$user->revokeEntitlement('premium');
```

<a name="subscriptions"></a>
## Subscriptions

Subscriptions are created and kept up to date by [webhooks](#handling-webhooks). Each subscription is named after its first entitlement.

Webhooks are matched to your models through the local `customers` table, using the event's app user ID, original app user ID and aliases. A user's purchases are only synced once they are linked with `createAsRevenueCatCustomer`, `createOrGetRevenueCatCustomer` or `linkRevenueCatCustomer`. Events for unknown app user IDs are acknowledged and ignored.

<a name="checking-subscription-status"></a>
### Checking Subscription Status

```php
if ($user->subscribed()) {
    // ...
}

if ($user->subscribed('premium')) {
    // ...
}

$user->subscribedToProduct('premium_monthly');
$user->subscribedToProduct(['premium_monthly', 'premium_yearly'], 'premium');
$user->onTrial('premium');

$subscription = $user->subscription('premium');

$subscription->valid();
$subscription->active();
$subscription->onTrial();
$subscription->canceled();
$subscription->onGracePeriod();
$subscription->ended();
$subscription->paused();
$subscription->recurring();
```

Query scopes are also available:

```php
use PeterSowah\LaravelCashierRevenueCat\Models\Subscription;

Subscription::query()->active()->get();
Subscription::query()->onTrial()->get();
Subscription::query()->canceled()->get();
Subscription::query()->ended()->get();
```

<a name="managing-subscriptions"></a>
### Managing Subscriptions

These methods call RevenueCat. Cancellation is only supported by RevenueCat for Web Billing and Play Store subscriptions:

```php
$subscription->cancel();
$subscription->refund();
$subscription->extend(days: 7, reason: 'service_issue');
$subscription->extendUntil(now()->addMonth());

$subscription->managementUrl();
$subscription->entitlements();
$subscription->transactions();

$subscription->syncRevenueCatStatus();
$subscription->asRevenueCatSubscription();
```

To list a customer's subscriptions straight from RevenueCat:

```php
$user->revenueCatSubscriptions();
$user->revenueCatSubscriptions(['environment' => 'production']);
```

<a name="purchases-events--invoices"></a>
## Purchases, Events & Invoices

```php
$user->revenueCatPurchases();
$user->revenueCatEvents();
$user->invoices();
$user->invoiceUrl($invoiceId);
$user->restorePurchase($orderId);
```

<a name="offerings"></a>
## Offerings

```php
$user->getCurrentOffering();
$user->getOfferings();
$user->getProducts();

$user->assignOffering('ofrng1a2b3c4');
$user->assignOffering(null);
```

<a name="virtual-currencies"></a>
## Virtual Currencies

```php
$user->virtualCurrencyBalances();
$user->virtualCurrencyBalance('GLD');

$user->creditVirtualCurrency('GLD', 100, reference: 'daily-bonus');
$user->debitVirtualCurrency('GLD', 25, reference: "order-{$order->id}");

$user->adjustVirtualCurrencies(['GLD' => 100, 'SLV' => -10]);
```

<a name="handling-webhooks"></a>
## Handling Webhooks

Cashier registers a `POST /webhook/revenuecat` route named `cashier-revenue-cat.webhook`. In your RevenueCat dashboard, add a webhook pointing to this URL and set its **Authorization header** to the value of `REVENUECAT_WEBHOOK_SECRET`. Requests without a matching header are rejected with a `403`.

The path may be changed with `REVENUECAT_WEBHOOK_ENDPOINT`. To register the route yourself, call `Cashier::ignoreRoutes()` in the `register` method of your `AppServiceProvider`.

The webhook route does not use the `web` middleware group, so no CSRF exception is needed.

<a name="webhook-events"></a>
### Webhook Events

Cashier handles the following RevenueCat event types and keeps the `subscriptions` table in sync:

| RevenueCat event | Local effect | Event dispatched |
| --- | --- | --- |
| `INITIAL_PURCHASE` | Creates or updates the subscription | `SubscriptionCreated` / `SubscriptionUpdated` |
| `RENEWAL`, `UNCANCELLATION`, `REFUND_REVERSED` | Reactivates the subscription | `SubscriptionUpdated` |
| `PRODUCT_CHANGE`, `SUBSCRIPTION_EXTENDED` | Updates the subscription | `SubscriptionUpdated` |
| `BILLING_ISSUE` | Marks the subscription in grace period | `SubscriptionUpdated` |
| `SUBSCRIPTION_PAUSED` | Marks the subscription as paused | `SubscriptionUpdated` |
| `CANCELLATION` | Marks the subscription as canceled | `SubscriptionCanceled` |
| `EXPIRATION` | Marks the subscription as expired | `SubscriptionExpired` |
| `TRANSFER` | Moves subscriptions to the new customer | — |

Every webhook dispatches `WebhookReceived`, and every handled webhook also dispatches `WebhookHandled`. Use these to react to the other event types, such as `NON_RENEWING_PURCHASE`, `TEMPORARY_ENTITLEMENT_GRANT`, `VIRTUAL_CURRENCY_TRANSACTION` or `INVOICE_ISSUANCE`:

```php
use Illuminate\Support\Facades\Event;
use PeterSowah\LaravelCashierRevenueCat\Events\SubscriptionCreated;
use PeterSowah\LaravelCashierRevenueCat\Events\WebhookReceived;

Event::listen(function (SubscriptionCreated $event) {
    $event->billable->notify(new WelcomeToPremium($event->subscription));
});

Event::listen(function (WebhookReceived $event) {
    if ($event->payload['event']['type'] === 'NON_RENEWING_PURCHASE') {
        // ...
    }
});
```

<a name="defining-webhook-event-handlers"></a>
### Defining Webhook Event Handlers

To handle additional events in the controller, extend Cashier's webhook controller. Methods are named `handle` followed by the studly-cased event type:

```php
namespace App\Http\Controllers;

use PeterSowah\LaravelCashierRevenueCat\Http\Controllers\WebhookController as CashierController;
use Symfony\Component\HttpFoundation\Response;

class WebhookController extends CashierController
{
    protected function handleNonRenewingPurchase(array $payload): Response
    {
        // ...

        return $this->successMethod();
    }
}
```

Then point `REVENUECAT_WEBHOOK_HANDLER` at your controller:

```ini
REVENUECAT_WEBHOOK_HANDLER='App\Http\Controllers\WebhookController'
```

<a name="using-the-api-directly"></a>
## Using the API Directly

The `RevenueCat` facade covers the customer, subscription, purchase, entitlement, offering, package, product, virtual currency, invoice and metrics endpoints of the v2 API:

```php
use PeterSowah\LaravelCashierRevenueCat\Facades\RevenueCat;

RevenueCat::getCustomer('user_1', ['expand' => ['attributes']]);
RevenueCat::listCustomerSubscriptions('user_1');
RevenueCat::searchSubscriptions($originalTransactionId);
RevenueCat::refundSubscriptionTransaction($subscriptionId, $transactionId, revoke: true);

RevenueCat::createEntitlement('premium', 'Premium');
RevenueCat::attachProductsToEntitlement($entitlementId, [$productId]);
RevenueCat::createOffering('default', 'Default');
RevenueCat::createPackage($offeringId, '$rc_monthly', 'Monthly');

RevenueCat::getOverviewMetrics();
RevenueCat::getChart('revenue', ['start_date' => '2026-01-01']);
```

Any other endpoint may be called relative to your project:

```php
RevenueCat::request('GET', 'apps');
RevenueCat::request('POST', 'paywalls/pw123/actions/publish');
```

<a name="pagination"></a>
### Pagination

List endpoints return a single page. To iterate every page lazily, pass a closure that accepts the pagination parameters to `paginate`:

```php
RevenueCat::paginate(fn (array $params) => RevenueCat::listCustomers($params + ['limit' => 100]))
    ->each(function (array $customer) {
        // ...
    });
```

<a name="errors--retries"></a>
### Errors & Retries

Failed requests throw a `RevenueCatException`, which exposes the details returned by RevenueCat:

```php
use PeterSowah\LaravelCashierRevenueCat\Exceptions\RevenueCatException;

try {
    RevenueCat::getCustomer('user_1');
} catch (RevenueCatException $e) {
    $e->getStatusCode();
    $e->getErrorType();
    $e->getParam();
    $e->isRetryable();
    $e->getDocUrl();
    $e->isNotFound();
    $e->isRateLimited();
}
```

Rate limited requests are retried after the `Retry-After` delay. Server errors and connection failures are retried for `GET` and `DELETE` requests only, so writes are never sent twice. The number of retries is set with `REVENUECAT_MAX_RETRIES` (default `2`).

<a name="testing"></a>
## Testing

Since Cashier uses Laravel's HTTP client, you may fake RevenueCat in your own tests:

```php
Http::fake([
    'api.revenuecat.com/v2/*' => Http::response(['object' => 'list', 'items' => []]),
]);
```

Run the package's test suite with:

```shell
composer test
```

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
