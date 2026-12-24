<?php

namespace PeterSowah\LaravelCashierRevenueCat;

use Illuminate\Database\Eloquent\Model;
use PeterSowah\LaravelCashierRevenueCat\Models\Customer;
use PeterSowah\LaravelCashierRevenueCat\Models\Subscription;

class Cashier
{
    public static string $customerModel = Customer::class;

    public static string $subscriptionModel = Subscription::class;

    public static bool $registersRoutes = true;

    public static function findBillable(?string $appUserId): ?Model
    {
        if ($appUserId === null || $appUserId === '') {
            return null;
        }

        return static::$customerModel::query()
            ->where('revenuecat_id', $appUserId)
            ->first()
            ?->billable;
    }

    public static function useCustomerModel(string $customerModel): void
    {
        static::$customerModel = $customerModel;
    }

    public static function useSubscriptionModel(string $subscriptionModel): void
    {
        static::$subscriptionModel = $subscriptionModel;
    }

    public static function ignoreRoutes(): self
    {
        static::$registersRoutes = false;

        return new self;
    }

    public static function api(): RevenueCat
    {
        return app(RevenueCat::class);
    }
}
