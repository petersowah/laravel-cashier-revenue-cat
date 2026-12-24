<?php

namespace PeterSowah\LaravelCashierRevenueCat\Concerns;

use DateTimeInterface;
use Illuminate\Support\Collection;
use PeterSowah\LaravelCashierRevenueCat\Cashier;
use PeterSowah\LaravelCashierRevenueCat\Exceptions\InvalidEntitlement;

trait ManagesEntitlements
{
    public function entitlements(): Collection
    {
        if (! $this->hasRevenueCatId()) {
            return new Collection;
        }

        return Cashier::api()
            ->paginate(fn (array $params) => Cashier::api()->listCustomerActiveEntitlements($this->revenueCatId(), $params))
            ->collect()
            ->filter(fn (array $entitlement) => is_null($entitlement['expires_at'] ?? null) || $entitlement['expires_at'] > now()->getTimestampMs())
            ->keyBy('entitlement_id');
    }

    public function getEntitlements(): array
    {
        return $this->entitlements()->all();
    }

    public function getEntitlement(string $entitlement): ?array
    {
        $entitlements = $this->entitlements();

        if ($entitlements->has($entitlement)) {
            return $entitlements->get($entitlement);
        }

        if ($entitlements->isEmpty()) {
            return null;
        }

        $id = Cashier::api()->findEntitlementByLookupKey($entitlement)['id'] ?? null;

        return $id ? $entitlements->get($id) : null;
    }

    public function hasEntitlement(string $entitlement): bool
    {
        return ! is_null($this->getEntitlement($entitlement));
    }

    public function grantEntitlement(string $entitlement, DateTimeInterface $expiresAt): array
    {
        $this->assertCustomerExists();

        return Cashier::api()->grantEntitlement($this->revenueCatId(), $this->resolveEntitlementId($entitlement), $expiresAt);
    }

    public function revokeEntitlement(string $entitlement): array
    {
        $this->assertCustomerExists();

        return Cashier::api()->revokeGrantedEntitlement($this->revenueCatId(), $this->resolveEntitlementId($entitlement));
    }

    protected function resolveEntitlementId(string $entitlement): string
    {
        if ($found = Cashier::api()->findEntitlementByLookupKey($entitlement)) {
            return $found['id'];
        }

        if (str_starts_with($entitlement, 'entl')) {
            return $entitlement;
        }

        throw InvalidEntitlement::notFound($entitlement);
    }
}
