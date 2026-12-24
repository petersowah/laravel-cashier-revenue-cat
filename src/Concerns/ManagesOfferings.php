<?php

namespace PeterSowah\LaravelCashierRevenueCat\Concerns;

use PeterSowah\LaravelCashierRevenueCat\Cashier;

trait ManagesOfferings
{
    public function assignOffering(?string $offeringId): array
    {
        $this->assertCustomerExists();

        return Cashier::api()->assignOffering($this->revenueCatId(), $offeringId);
    }

    public function getCurrentOffering(): ?array
    {
        return Cashier::api()->getCurrentOffering();
    }

    public function getOfferings(array $params = []): array
    {
        return Cashier::api()->listOfferings($params)['items'] ?? [];
    }

    public function getProducts(array $params = []): array
    {
        return Cashier::api()->listProducts($params)['items'] ?? [];
    }
}
