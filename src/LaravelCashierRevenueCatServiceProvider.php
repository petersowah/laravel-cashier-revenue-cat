<?php

namespace PeterSowah\LaravelCashierRevenueCat;

use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class LaravelCashierRevenueCatServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-cashier-revenue-cat')
            ->hasConfigFile('cashier-revenue-cat')
            ->hasMigrations([
                'create_customers_table',
                'create_subscriptions_table',
            ]);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(RevenueCat::class, fn ($app) => new RevenueCat(
            (string) $app['config']->get('cashier-revenue-cat.api.key'),
            (string) $app['config']->get('cashier-revenue-cat.api.project_id'),
            (string) $app['config']->get('cashier-revenue-cat.api.base_url', 'https://api.revenuecat.com'),
            (int) $app['config']->get('cashier-revenue-cat.api.retries', 2),
        ));

        $this->app->alias(RevenueCat::class, 'revenuecat');
    }

    public function packageBooted(): void
    {
        if (Cashier::$registersRoutes) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }
    }
}
