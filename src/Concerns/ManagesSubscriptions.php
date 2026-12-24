<?php

namespace PeterSowah\LaravelCashierRevenueCat\Concerns;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use PeterSowah\LaravelCashierRevenueCat\Cashier;
use PeterSowah\LaravelCashierRevenueCat\Enums\SubscriptionStatus;
use PeterSowah\LaravelCashierRevenueCat\Models\Subscription;

trait ManagesSubscriptions
{
    public function subscriptions(): MorphMany
    {
        return $this->morphMany(Cashier::$subscriptionModel, 'billable')->orderByDesc('created_at');
    }

    public function subscription(?string $name = null): ?Subscription
    {
        $subscription = $this->subscriptions
            ->when($name, fn (Collection $subscriptions) => $subscriptions->where('name', $name))
            ->first();

        return $subscription instanceof Subscription ? $subscription : null;
    }

    public function subscribed(?string $name = null, ?string $product = null): bool
    {
        $subscription = $this->subscription($name);

        if (! $subscription || ! $subscription->valid()) {
            return false;
        }

        return ! $product || $subscription->hasProduct($product);
    }

    public function subscribedToProduct(string|array $products, ?string $name = null): bool
    {
        $subscription = $this->subscription($name);

        if (! $subscription || ! $subscription->valid()) {
            return false;
        }

        return collect($products)->contains(fn (string $product) => $subscription->hasProduct($product));
    }

    public function onTrial(?string $name = null): bool
    {
        return (bool) $this->subscription($name)?->onTrial();
    }

    public function getActiveSubscription(): ?Subscription
    {
        $subscription = $this->subscriptions()->whereIn('status', SubscriptionStatus::activeCases())->first();

        return $subscription instanceof Subscription ? $subscription : null;
    }

    public function hasActiveSubscription(): bool
    {
        return $this->subscriptions()->whereIn('status', SubscriptionStatus::activeCases())->exists();
    }

    public function revenueCatSubscriptions(array $params = []): Collection
    {
        if (! $this->hasRevenueCatId()) {
            return new Collection;
        }

        return Cashier::api()
            ->paginate(fn (array $page) => Cashier::api()->listCustomerSubscriptions($this->revenueCatId(), $page + $params))
            ->collect();
    }
}
