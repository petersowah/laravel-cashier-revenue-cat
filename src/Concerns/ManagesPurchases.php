<?php

namespace PeterSowah\LaravelCashierRevenueCat\Concerns;

use Illuminate\Support\Collection;
use PeterSowah\LaravelCashierRevenueCat\Cashier;

trait ManagesPurchases
{
    public function revenueCatPurchases(array $params = []): Collection
    {
        if (! $this->hasRevenueCatId()) {
            return new Collection;
        }

        return Cashier::api()
            ->paginate(fn (array $page) => Cashier::api()->listCustomerPurchases($this->revenueCatId(), $page + $params))
            ->collect();
    }

    public function getNonSubscriptions(array $params = []): array
    {
        return $this->revenueCatPurchases($params)->all();
    }

    public function revenueCatEvents(array $params = []): Collection
    {
        if (! $this->hasRevenueCatId()) {
            return new Collection;
        }

        return Cashier::api()
            ->paginate(fn (array $page) => Cashier::api()->listCustomerEvents($this->revenueCatId(), $page + $params))
            ->collect();
    }

    public function getSubscriptionHistory(array $params = []): array
    {
        return $this->revenueCatEvents($params)->all();
    }

    public function invoices(array $params = []): Collection
    {
        if (! $this->hasRevenueCatId()) {
            return new Collection;
        }

        return Cashier::api()
            ->paginate(fn (array $page) => Cashier::api()->listCustomerInvoices($this->revenueCatId(), $page + $params))
            ->collect();
    }

    public function invoiceUrl(string $invoiceId): ?string
    {
        $this->assertCustomerExists();

        return Cashier::api()->getCustomerInvoiceUrl($this->revenueCatId(), $invoiceId);
    }

    public function restorePurchase(string $orderId): array
    {
        $this->assertCustomerExists();

        return Cashier::api()->restorePurchaseByOrderId($this->revenueCatId(), $orderId);
    }
}
