<?php

namespace PeterSowah\LaravelCashierRevenueCat\Models;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use LogicException;
use PeterSowah\LaravelCashierRevenueCat\Cashier;
use PeterSowah\LaravelCashierRevenueCat\Enums\SubscriptionStatus;

/**
 * @property string $name
 * @property string|null $revenuecat_id
 * @property string|null $store_subscription_id
 * @property SubscriptionStatus $status
 * @property string|null $price
 * @property string|null $currency
 * @property string|null $product_id
 * @property string|null $store
 * @property string|null $environment
 * @property Carbon|null $current_period_started_at
 * @property Carbon|null $current_period_ended_at
 * @property Carbon|null $trial_started_at
 * @property Carbon|null $trial_ended_at
 * @property Carbon|null $canceled_at
 * @property Carbon|null $ended_at
 * @property Carbon|null $paused_at
 * @property Carbon|null $resumed_at
 * @property array|null $metadata
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Model $billable
 */
class Subscription extends Model
{
    protected $guarded = [];

    protected $casts = [
        'current_period_started_at' => 'datetime',
        'current_period_ended_at' => 'datetime',
        'trial_started_at' => 'datetime',
        'trial_ended_at' => 'datetime',
        'canceled_at' => 'datetime',
        'ended_at' => 'datetime',
        'paused_at' => 'datetime',
        'resumed_at' => 'datetime',
        'metadata' => 'array',
        'status' => SubscriptionStatus::class,
    ];

    protected $attributes = [
        'status' => 'active',
    ];

    public function getTable(): string
    {
        return config('cashier-revenue-cat.database.subscriptions_table', 'subscriptions');
    }

    public function billable(): MorphTo
    {
        return $this->morphTo();
    }

    public function hasProduct(string $product): bool
    {
        return $this->product_id === $product;
    }

    public function valid(): bool
    {
        return ! $this->ended() && ($this->active() || $this->onTrial() || $this->onGracePeriod());
    }

    public function active(): bool
    {
        return $this->status->isActive() && ! $this->ended();
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', SubscriptionStatus::activeCases())
            ->whereNot(fn (Builder $query) => $this->whereDeadlinePassed($query));
    }

    public function onTrial(): bool
    {
        return $this->trial_ended_at && $this->trial_ended_at->isFuture();
    }

    public function scopeOnTrial(Builder $query): void
    {
        $query->whereNotNull('trial_ended_at')->where('trial_ended_at', '>', Carbon::now());
    }

    public function canceled(): bool
    {
        return ! is_null($this->canceled_at);
    }

    public function cancelled(): bool
    {
        return $this->canceled();
    }

    public function scopeCanceled(Builder $query): void
    {
        $query->whereNotNull('canceled_at');
    }

    public function onGracePeriod(): bool
    {
        return $this->ended_at && $this->ended_at->isFuture()
            && ($this->canceled() || $this->status === SubscriptionStatus::GRACE_PERIOD);
    }

    public function ended(): bool
    {
        if ($this->status === SubscriptionStatus::EXPIRED) {
            return true;
        }

        return ($this->canceled() || $this->status === SubscriptionStatus::GRACE_PERIOD)
            && (bool) $this->ended_at?->isPast();
    }

    public function scopeEnded(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('status', SubscriptionStatus::EXPIRED)
            ->orWhere(fn (Builder $query) => $this->whereDeadlinePassed($query)));
    }

    protected function whereDeadlinePassed(Builder $query): void
    {
        $query->where('ended_at', '<=', Carbon::now())
            ->where(fn (Builder $query) => $query
                ->whereNotNull('canceled_at')
                ->orWhere('status', SubscriptionStatus::GRACE_PERIOD));
    }

    public function recurring(): bool
    {
        return ! $this->onTrial() && ! $this->canceled() && ! $this->ended();
    }

    public function paused(): bool
    {
        return $this->status === SubscriptionStatus::PAUSED;
    }

    public function revenueCatId(): string
    {
        if ($this->revenuecat_id) {
            return $this->revenuecat_id;
        }

        if (! $this->store_subscription_id) {
            throw new LogicException('This subscription has no store subscription identifier to look up in RevenueCat.');
        }

        $id = Cashier::api()->searchSubscriptions($this->store_subscription_id)['items'][0]['id'] ?? null;

        if (! $id) {
            throw new LogicException("No RevenueCat subscription found for [{$this->store_subscription_id}].");
        }

        $this->forceFill(['revenuecat_id' => $id])->save();

        return $id;
    }

    public function asRevenueCatSubscription(array $params = []): array
    {
        return Cashier::api()->getSubscription($this->revenueCatId(), $params);
    }

    public function syncRevenueCatStatus(): self
    {
        $subscription = $this->asRevenueCatSubscription();

        $status = SubscriptionStatus::fromApiStatus($subscription['status'] ?? 'unknown');
        $periodStartsAt = $this->toCarbon($subscription['current_period_starts_at'] ?? null);
        $periodEndsAt = $this->toCarbon($subscription['current_period_ends_at'] ?? null);

        $this->forceFill([
            'status' => $status,
            'store' => $subscription['store'] ?? $this->store,
            'environment' => $subscription['environment'] ?? $this->environment,
            'current_period_started_at' => $periodStartsAt ?? $this->current_period_started_at,
            'current_period_ended_at' => $periodEndsAt ?? $this->current_period_ended_at,
            'ended_at' => $this->toCarbon($subscription['ends_at'] ?? null) ?? $this->ended_at,
        ]);

        if ($status === SubscriptionStatus::TRIAL) {
            $this->forceFill([
                'trial_started_at' => $this->trial_started_at ?? $periodStartsAt,
                'trial_ended_at' => $periodEndsAt ?? $this->trial_ended_at,
            ]);
        }

        match ($subscription['auto_renewal_status'] ?? null) {
            'will_renew', 'will_change_product', 'has_already_renewed' => $this->forceFill([
                'canceled_at' => null,
                'ended_at' => null,
            ]),
            'will_not_renew' => $this->forceFill([
                'canceled_at' => $this->canceled_at ?? Carbon::now(),
                'ended_at' => $this->ended_at ?? $periodEndsAt,
            ]),
            default => null,
        };

        $this->save();

        return $this;
    }

    public function cancel(): self
    {
        $subscription = Cashier::api()->cancelSubscription($this->revenueCatId());

        $this->forceFill([
            'status' => SubscriptionStatus::CANCELED,
            'canceled_at' => Carbon::now(),
            'ended_at' => $this->toCarbon($subscription['ends_at'] ?? $subscription['current_period_ends_at'] ?? null)
                ?? $this->current_period_ended_at
                ?? Carbon::now(),
        ])->save();

        return $this;
    }

    public function refund(): self
    {
        Cashier::api()->refundSubscription($this->revenueCatId());

        $this->forceFill([
            'status' => SubscriptionStatus::EXPIRED,
            'canceled_at' => $this->canceled_at ?? Carbon::now(),
            'ended_at' => Carbon::now(),
        ])->save();

        return $this;
    }

    public function extend(int $days, ?string $reason = null): self
    {
        Cashier::api()->extendSubscription($this->revenueCatId(), $days, $reason);

        return $this->syncRevenueCatStatus();
    }

    public function extendUntil(DateTimeInterface $until, ?string $reason = null): self
    {
        Cashier::api()->extendSubscriptionUntil($this->revenueCatId(), $until, $reason);

        return $this->syncRevenueCatStatus();
    }

    public function managementUrl(): ?string
    {
        return Cashier::api()->getSubscriptionManagementUrl($this->revenueCatId())['management_url'] ?? null;
    }

    public function entitlements(): Collection
    {
        return Cashier::api()
            ->paginate(fn (array $params) => Cashier::api()->listSubscriptionEntitlements($this->revenueCatId(), $params))
            ->collect();
    }

    public function transactions(array $params = []): Collection
    {
        return Cashier::api()
            ->paginate(fn (array $page) => Cashier::api()->listSubscriptionTransactions($this->revenueCatId(), $page + $params))
            ->collect();
    }

    public function markAsExpired(): self
    {
        $this->forceFill(['status' => SubscriptionStatus::EXPIRED])->save();

        return $this;
    }

    public function markAsGracePeriod(): self
    {
        $this->forceFill(['status' => SubscriptionStatus::GRACE_PERIOD])->save();

        return $this;
    }

    protected function toCarbon(?int $milliseconds): ?Carbon
    {
        return $milliseconds === null ? null : Carbon::createFromTimestampMs($milliseconds);
    }
}
