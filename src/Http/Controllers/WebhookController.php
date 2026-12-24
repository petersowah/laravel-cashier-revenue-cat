<?php

namespace PeterSowah\LaravelCashierRevenueCat\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use PeterSowah\LaravelCashierRevenueCat\Cashier;
use PeterSowah\LaravelCashierRevenueCat\Enums\SubscriptionStatus;
use PeterSowah\LaravelCashierRevenueCat\Events\SubscriptionCanceled;
use PeterSowah\LaravelCashierRevenueCat\Events\SubscriptionCreated;
use PeterSowah\LaravelCashierRevenueCat\Events\SubscriptionExpired;
use PeterSowah\LaravelCashierRevenueCat\Events\SubscriptionUpdated;
use PeterSowah\LaravelCashierRevenueCat\Events\WebhookHandled;
use PeterSowah\LaravelCashierRevenueCat\Events\WebhookReceived;
use PeterSowah\LaravelCashierRevenueCat\Http\Middleware\VerifyWebhookAuthorization;
use PeterSowah\LaravelCashierRevenueCat\Models\Subscription;
use Symfony\Component\HttpFoundation\Response;

class WebhookController
{
    public function __invoke(Request $request): Response
    {
        return $this->handleWebhook($request);
    }

    public function handleWebhook(Request $request): Response
    {
        VerifyWebhookAuthorization::verify($request);

        $payload = $request->all();

        $method = 'handle'.Str::studly(strtolower((string) Arr::get($payload, 'event.type')));

        WebhookReceived::dispatch($payload);

        if (method_exists($this, $method)) {
            $response = $this->{$method}($payload);

            WebhookHandled::dispatch($payload);

            return $response;
        }

        return $this->missingMethod($payload);
    }

    protected function handleInitialPurchase(array $payload): Response
    {
        return $this->handleSubscriptionChange($payload);
    }

    protected function handleRenewal(array $payload): Response
    {
        return $this->handleSubscriptionChange($payload, fn (Subscription $subscription) => $subscription->forceFill([
            'canceled_at' => null,
            'ended_at' => null,
        ]));
    }

    protected function handleUncancellation(array $payload): Response
    {
        return $this->handleRenewal($payload);
    }

    protected function handleProductChange(array $payload): Response
    {
        return $this->handleSubscriptionChange($payload);
    }

    protected function handleSubscriptionExtended(array $payload): Response
    {
        return $this->handleSubscriptionChange($payload, function (Subscription $subscription, array $event) {
            if ($subscription->canceled() && $expiresAt = $this->timestamp($event, 'expiration_at_ms')) {
                $subscription->ended_at = $expiresAt;
            }
        });
    }

    protected function handleRefundReversed(array $payload): Response
    {
        return $this->handleRenewal($payload);
    }

    protected function handleBillingIssue(array $payload): Response
    {
        return $this->handleSubscriptionChange($payload, function (Subscription $subscription, array $event) {
            if ($gracePeriodEndsAt = $this->timestamp($event, 'grace_period_expiration_at_ms')) {
                $subscription->ended_at = $gracePeriodEndsAt;
            }
        });
    }

    protected function handleSubscriptionPaused(array $payload): Response
    {
        return $this->handleSubscriptionChange($payload, fn (Subscription $subscription) => $subscription->forceFill([
            'status' => $subscription->exists ? $subscription->getOriginal('status') : SubscriptionStatus::ACTIVE,
            'paused_at' => $subscription->paused_at ?? Carbon::now(),
        ]));
    }

    protected function handleCancellation(array $payload): Response
    {
        $event = $payload['event'];

        if (! $subscription = $this->syncSubscription($event)) {
            return $this->successMethod();
        }

        $subscription->forceFill([
            'status' => SubscriptionStatus::CANCELED,
            'canceled_at' => $this->timestamp($event, 'event_timestamp_ms') ?? Carbon::now(),
            'ended_at' => $this->timestamp($event, 'expiration_at_ms') ?? Carbon::now(),
        ])->save();

        SubscriptionCanceled::dispatch($subscription->billable, $subscription, $payload);

        return $this->successMethod();
    }

    protected function handleExpiration(array $payload): Response
    {
        $event = $payload['event'];

        if (! $subscription = $this->syncSubscription($event)) {
            return $this->successMethod();
        }

        $subscription->forceFill([
            'status' => SubscriptionStatus::EXPIRED,
            'ended_at' => $this->timestamp($event, 'expiration_at_ms') ?? Carbon::now(),
        ])->save();

        SubscriptionExpired::dispatch($subscription->billable, $subscription, $payload);

        return $this->successMethod();
    }

    protected function handleTransfer(array $payload): Response
    {
        $event = $payload['event'];

        $to = collect($event['transferred_to'] ?? [])
            ->map(fn ($appUserId) => Cashier::findBillable($appUserId))
            ->filter()
            ->first();

        collect($event['transferred_from'] ?? [])
            ->map(fn ($appUserId) => Cashier::findBillable($appUserId))
            ->filter()
            ->reject(fn (Model $from) => $to && $from->is($to))
            ->each(fn (Model $from) => $to
                ? $this->moveSubscriptions($from, $to)
                : $this->expireSubscriptions($from, $payload));

        return $this->successMethod();
    }

    protected function moveSubscriptions(Model $from, Model $to): void
    {
        $this->subscriptionsFor($from)->update([
            'billable_type' => $to->getMorphClass(),
            'billable_id' => $to->getKey(),
        ]);
    }

    protected function expireSubscriptions(Model $billable, array $payload): void
    {
        $this->subscriptionsFor($billable)
            ->where('status', '!=', SubscriptionStatus::EXPIRED)
            ->get()
            ->whereInstanceOf(Subscription::class)
            ->each(function (Subscription $subscription) use ($billable, $payload) {
                $subscription->forceFill([
                    'status' => SubscriptionStatus::EXPIRED,
                    'ended_at' => Carbon::now(),
                ])->save();

                SubscriptionExpired::dispatch($billable, $subscription, $payload);
            });
    }

    protected function handleSubscriptionChange(array $payload, ?callable $callback = null): Response
    {
        $event = $payload['event'];

        if (! $subscription = $this->syncSubscription($event, $callback)) {
            return $this->successMethod();
        }

        $subscription->wasRecentlyCreated
            ? SubscriptionCreated::dispatch($subscription->billable, $subscription, $payload)
            : SubscriptionUpdated::dispatch($subscription->billable, $subscription, $payload);

        return $this->successMethod();
    }

    protected function syncSubscription(array $event, ?callable $callback = null): ?Subscription
    {
        $storeSubscriptionId = $event['original_transaction_id'] ?? $event['transaction_id'] ?? null;

        if (! $storeSubscriptionId || ! $billable = $this->findBillable($event)) {
            return null;
        }

        $subscription = $this->findSubscription($billable, (string) $storeSubscriptionId, $event);

        if ($this->isStale($subscription, $event)) {
            return null;
        }

        $subscription->billable()->associate($billable);

        $subscription->forceFill(array_filter([
            'name' => $event['entitlement_ids'][0] ?? $event['entitlement_id'] ?? $subscription->name ?? 'default',
            'store_subscription_id' => (string) $storeSubscriptionId,
            'product_id' => $event['product_id'] ?? null,
            'status' => SubscriptionStatus::fromWebhookEvent($event),
            'store' => $event['store'] ?? null,
            'environment' => $event['environment'] ?? null,
            'price' => isset($event['price_in_purchased_currency']) ? (string) $event['price_in_purchased_currency'] : null,
            'currency' => $event['currency'] ?? null,
            'current_period_started_at' => $this->timestamp($event, 'purchased_at_ms'),
            'current_period_ended_at' => $this->timestamp($event, 'expiration_at_ms'),
        ], fn ($value) => $value !== null));

        if (($event['period_type'] ?? null) === 'TRIAL') {
            $subscription->forceFill([
                'trial_started_at' => $subscription->trial_started_at ?? $this->timestamp($event, 'purchased_at_ms'),
                'trial_ended_at' => $this->timestamp($event, 'expiration_at_ms'),
            ]);
        }

        if (isset($event['event_timestamp_ms'])) {
            $subscription->metadata = array_merge($subscription->metadata ?? [], [
                'revenuecat_event_timestamp_ms' => (int) $event['event_timestamp_ms'],
            ]);
        }

        if ($callback) {
            $callback($subscription, $event);
        }

        $subscription->save();

        return $subscription;
    }

    protected function findSubscription(Model $billable, string $storeSubscriptionId, array $event): Subscription
    {
        $subscription = Cashier::$subscriptionModel::query()
            ->where('store_subscription_id', $storeSubscriptionId)
            ->first();

        $subscription ??= $this->subscriptionsFor($billable)
            ->whereNull('store_subscription_id')
            ->whereNull('revenuecat_id')
            ->where('product_id', $event['product_id'] ?? null)
            ->latest()
            ->first();

        return $subscription ?? new Cashier::$subscriptionModel;
    }

    protected function isStale(Subscription $subscription, array $event): bool
    {
        $lastProcessed = $subscription->metadata['revenuecat_event_timestamp_ms'] ?? null;

        return $subscription->exists
            && $lastProcessed !== null
            && isset($event['event_timestamp_ms'])
            && (int) $event['event_timestamp_ms'] < (int) $lastProcessed;
    }

    protected function subscriptionsFor(Model $billable): Builder
    {
        return Cashier::$subscriptionModel::query()
            ->where('billable_type', $billable->getMorphClass())
            ->where('billable_id', $billable->getKey());
    }

    protected function findBillable(array $event): ?Model
    {
        return collect([$event['app_user_id'] ?? null, $event['original_app_user_id'] ?? null, ...($event['aliases'] ?? [])])
            ->filter()
            ->unique()
            ->map(fn ($appUserId) => Cashier::findBillable($appUserId))
            ->filter()
            ->first();
    }

    protected function timestamp(array $event, string $key): ?Carbon
    {
        return isset($event[$key]) ? Carbon::createFromTimestampMs($event[$key]) : null;
    }

    protected function successMethod(array $parameters = []): Response
    {
        return new Response('Webhook Handled', 200);
    }

    protected function missingMethod(array $parameters = []): Response
    {
        return new Response;
    }
}
