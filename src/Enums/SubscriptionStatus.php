<?php

namespace PeterSowah\LaravelCashierRevenueCat\Enums;

use InvalidArgumentException;

enum SubscriptionStatus: string
{
    /**
     * Initial purchase or active subscription
     */
    case ACTIVE = 'active';

    /**
     * Subscription has been cancelled but still within paid period
     */
    case CANCELED = 'canceled';

    /**
     * Subscription has expired and access should be revoked
     */
    case EXPIRED = 'expired';

    /**
     * Subscription is in grace period due to payment issues
     */
    case GRACE_PERIOD = 'grace_period';

    /**
     * Subscription is paused (Google Play only)
     */
    case PAUSED = 'paused';

    /**
     * Subscription is in trial period
     */
    case TRIAL = 'trial';

    case BILLING_RETRY = 'billing_retry';

    case INCOMPLETE = 'incomplete';

    case UNKNOWN = 'unknown';

    /**
     * Get the description for the status
     */
    public function description(): string
    {
        return match ($this) {
            self::ACTIVE => 'Active subscription',
            self::CANCELED => 'Cancelled but still active until period ends',
            self::EXPIRED => 'Subscription has expired',
            self::GRACE_PERIOD => 'In grace period due to payment issues',
            self::PAUSED => 'Subscription is paused',
            self::TRIAL => 'In trial period',
            self::BILLING_RETRY => 'Billing is being retried and access is suspended',
            self::INCOMPLETE => 'Subscription is incomplete or scheduled to start in the future',
            self::UNKNOWN => 'Subscription is in an unknown state',
        };
    }

    /**
     * Check if the subscription is active
     */
    public function isActive(): bool
    {
        return match ($this) {
            self::ACTIVE, self::TRIAL, self::GRACE_PERIOD => true,
            default => false,
        };
    }

    /**
     * Get the status from a RevenueCat webhook event
     *
     * @throws InvalidArgumentException
     */
    public static function fromWebhookEvent(array $event): self
    {
        $trialing = ($event['period_type'] ?? null) === 'TRIAL' || ($event['is_trial_period'] ?? false);

        return match ($event['type']) {
            'INITIAL_PURCHASE', 'RENEWAL', 'UNCANCELLATION', 'PRODUCT_CHANGE', 'SUBSCRIPTION_EXTENDED',
            'REFUND_REVERSED', 'TEMPORARY_ENTITLEMENT_GRANT' => $trialing ? self::TRIAL : self::ACTIVE,
            'CANCELLATION' => self::CANCELED,
            'SUBSCRIPTION_PAUSED' => self::PAUSED,
            'BILLING_ISSUE' => self::GRACE_PERIOD,
            'EXPIRATION' => self::EXPIRED,
            default => throw new InvalidArgumentException("Unknown webhook event type: {$event['type']}"),
        };
    }

    public static function activeCases(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status) => $status->isActive()));
    }

    public static function fromApiStatus(string $status): self
    {
        return match ($status) {
            'trialing' => self::TRIAL,
            'active' => self::ACTIVE,
            'expired' => self::EXPIRED,
            'in_grace_period' => self::GRACE_PERIOD,
            'in_billing_retry' => self::BILLING_RETRY,
            'paused' => self::PAUSED,
            'incomplete' => self::INCOMPLETE,
            default => self::UNKNOWN,
        };
    }
}
