<?php

namespace PeterSowah\LaravelCashierRevenueCat\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Collection;
use LogicException;
use PeterSowah\LaravelCashierRevenueCat\Cashier;
use PeterSowah\LaravelCashierRevenueCat\Exceptions\CustomerAlreadyCreated;
use PeterSowah\LaravelCashierRevenueCat\Exceptions\InvalidCustomer;
use PeterSowah\LaravelCashierRevenueCat\Exceptions\RevenueCatException;
use PeterSowah\LaravelCashierRevenueCat\Models\Customer;

trait ManagesCustomer
{
    public function customer(): MorphOne
    {
        return $this->morphOne(Cashier::$customerModel, 'billable');
    }

    public function revenueCatAppUserId(): string
    {
        return (string) $this->getKey();
    }

    public function revenueCatId(): ?string
    {
        return $this->customer instanceof Customer ? $this->customer->revenuecat_id : null;
    }

    public function hasRevenueCatId(): bool
    {
        return ! is_null($this->revenueCatId());
    }

    public function getRevenueCatId(): string
    {
        $this->assertCustomerExists();

        return $this->revenueCatId();
    }

    public function getRevenueCatCustomerId(): string
    {
        return $this->getRevenueCatId();
    }

    public function createAsRevenueCatCustomer(array $attributes = []): Customer
    {
        if ($this->hasRevenueCatId()) {
            throw CustomerAlreadyCreated::exists($this, $this->revenueCatId());
        }

        Cashier::api()->createCustomer($appUserId = $this->revenueCatAppUserId(), $attributes);

        return $this->linkRevenueCatCustomer($appUserId);
    }

    public function createOrGetRevenueCatCustomer(array $attributes = []): Customer
    {
        if ($this->hasRevenueCatId()) {
            return $this->ensureCustomerModel($this->customer);
        }

        try {
            return $this->createAsRevenueCatCustomer($attributes);
        } catch (RevenueCatException $e) {
            if ($e->getStatusCode() !== 409) {
                throw $e;
            }

            return $this->linkRevenueCatCustomer($this->revenueCatAppUserId());
        }
    }

    public function linkRevenueCatCustomer(string $appUserId): Customer
    {
        $customer = $this->ensureCustomerModel($this->customer()->make(['revenuecat_id' => $appUserId]));

        if (! $customer->save()) {
            throw new LogicException("Unable to store the RevenueCat customer [{$appUserId}] locally.");
        }

        $this->setRelation('customer', $customer);

        return $customer;
    }

    public function asRevenueCatCustomer(array $expand = []): array
    {
        $this->assertCustomerExists();

        return Cashier::api()->getCustomer($this->revenueCatId(), array_filter(['expand' => $expand]));
    }

    public function revenueCatAttributes(): Collection
    {
        $this->assertCustomerExists();

        return Cashier::api()
            ->paginate(fn (array $params) => Cashier::api()->listCustomerAttributes($this->revenueCatId(), $params))
            ->collect()
            ->mapWithKeys(fn (array $attribute) => [$attribute['name'] => $attribute['value']]);
    }

    public function updateRevenueCatAttributes(array $attributes): array
    {
        $this->assertCustomerExists();

        return Cashier::api()->setCustomerAttributes($this->revenueCatId(), $attributes);
    }

    public function transferRevenueCatCustomerTo(string $targetAppUserId, ?array $appIds = null): array
    {
        $this->assertCustomerExists();

        return Cashier::api()->transferCustomer($this->revenueCatId(), $targetAppUserId, $appIds);
    }

    public function deleteAsRevenueCatCustomer(): void
    {
        $this->assertCustomerExists();

        $appUserId = $this->revenueCatId();

        Cashier::api()->deleteCustomer($appUserId);

        if (! $this->customer->delete()) {
            throw new LogicException("The RevenueCat customer [{$appUserId}] was deleted remotely, but the local record could not be deleted.");
        }

        $this->unsetRelation('customer');
    }

    protected function ensureCustomerModel(?Model $customer): Customer
    {
        if (! $customer instanceof Customer) {
            throw new LogicException('The RevenueCat customer model must extend '.Customer::class.'.');
        }

        return $customer;
    }

    protected function assertCustomerExists(): void
    {
        if (! $this->hasRevenueCatId()) {
            throw InvalidCustomer::notYetCreated($this);
        }
    }
}
