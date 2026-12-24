# Changelog

All notable changes to `laravel-cashier-revenue-cat` will be documented in this file.

## v2.0.0 - 2026-12-24

Full RevenueCat REST API v2 coverage, Cashier-style subscription syncing through webhooks, and fixes for the 1.x endpoints and webhook verification.

**This release contains breaking changes. Read the [upgrade guide](https://github.com/petersowah/laravel-cashier-revenue-cat/blob/v2.0.0/UPGRADE.md) before upgrading from 1.x.**

### Added

- API client built on Laravel's HTTP client, covering customers, attributes, aliases, active entitlements, subscriptions, purchases, events, invoices, entitlement grants, offering assignment, transfers, blocking, virtual currencies, subscription and purchase actions, transactions, entitlements, offerings, packages, products and metrics
- `paginate()` for lazily iterating list endpoints, and `request()` for any other project endpoint
- `RevenueCatException` with status code, error type, parameter, retryable flag and documentation URL
- Retries for rate-limited requests (honoring `Retry-After`), plus retries for server and connection errors on `GET`/`DELETE` only
- `Cashier` class with swappable customer and subscription models and `ignoreRoutes()`
- Billable concerns: `subscribed()`, `onTrial()`, `subscribedToProduct()`, `hasEntitlement()` by ID or lookup key, `grantEntitlement()`, `revokeEntitlement()`, `assignOffering()`, virtual currency balances and adjustments, invoices and purchase history
- Webhook controller that syncs local subscriptions and dispatches `SubscriptionCreated`, `SubscriptionUpdated`, `SubscriptionCanceled`, `SubscriptionExpired`, `WebhookReceived` and `WebhookHandled`
- `Subscription` methods: `cancel()`, `refund()`, `extend()`, `extendUntil()`, `managementUrl()`, `entitlements()`, `transactions()`, `syncRevenueCatStatus()`, plus `active`, `onTrial`, `canceled` and `ended` scopes

### Fixed

- Client methods that called endpoints that don't exist in the v2 API
- `Billable` calls to client methods that didn't exist
- Webhook verification now checks the `Authorization` header RevenueCat actually sends, using `hash_equals`; the webhook secret is no longer logged
- Webhooks now handle the real RevenueCat event types, including `EXPIRATION`, `UNCANCELLATION`, `TRANSFER` and `SUBSCRIPTION_EXTENDED`
- Out-of-order webhook events are ignored, and a scheduled pause keeps access until expiration

### Removed

- `RevenueCat::setClient()`, the webhook listener stub, the `cashier-revenue-cat:publish-webhook-handler` command, and the HMAC signature middleware
- Unused `cache`, `logging`, `error_handling`, `currency`, `model` and `api.version` configuration options
- `Subscription::cancelNow()`, `pause()` and `resume()`, which only changed local state

### Requirements

PHP 8.1+, Laravel 10, 11, 12 or 13.
