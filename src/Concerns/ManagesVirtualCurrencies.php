<?php

namespace PeterSowah\LaravelCashierRevenueCat\Concerns;

use Illuminate\Support\Collection;
use PeterSowah\LaravelCashierRevenueCat\Cashier;

trait ManagesVirtualCurrencies
{
    public function virtualCurrencyBalances(bool $includeEmpty = false): Collection
    {
        if (! $this->hasRevenueCatId()) {
            return new Collection;
        }

        return Cashier::api()
            ->paginate(fn (array $params) => Cashier::api()->listCustomerVirtualCurrencies($this->revenueCatId(), $params + [
                'include_empty_balances' => $includeEmpty,
            ]))
            ->collect()
            ->mapWithKeys(fn (array $balance) => [$balance['currency_code'] => $balance['balance']]);
    }

    public function virtualCurrencyBalance(string $code): int
    {
        return (int) $this->virtualCurrencyBalances(includeEmpty: true)->get($code, 0);
    }

    public function creditVirtualCurrency(string $code, int $amount, ?string $reference = null): array
    {
        return $this->adjustVirtualCurrencies([$code => abs($amount)], $reference);
    }

    public function debitVirtualCurrency(string $code, int $amount, ?string $reference = null): array
    {
        return $this->adjustVirtualCurrencies([$code => -abs($amount)], $reference);
    }

    public function adjustVirtualCurrencies(array $adjustments, ?string $reference = null): array
    {
        $this->assertCustomerExists();

        return Cashier::api()->createVirtualCurrencyTransaction($this->revenueCatId(), $adjustments, $reference);
    }
}
