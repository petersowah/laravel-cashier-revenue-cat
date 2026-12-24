<?php

namespace PeterSowah\LaravelCashierRevenueCat\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;
use PeterSowah\LaravelCashierRevenueCat\LaravelCashierRevenueCatServiceProvider;
use PeterSowah\LaravelCashierRevenueCat\Tests\Fixtures\User;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [
            LaravelCashierRevenueCatServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $app['config']->set('cashier-revenue-cat.api.key', 'test-api-key');
        $app['config']->set('cashier-revenue-cat.api.project_id', 'test-project-id');
        $app['config']->set('cashier-revenue-cat.api.retries', 0);
        $app['config']->set('cashier-revenue-cat.webhook.secret', 'test-webhook-secret');
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        foreach (['create_customers_table', 'create_subscriptions_table'] as $migration) {
            (include __DIR__."/../database/migrations/{$migration}.php")->up();
        }
    }

    protected function createUser(string $description = 'peter'): User
    {
        return User::create([
            'email' => "{$description}@example.com",
            'name' => 'Peter Sowah',
        ]);
    }

    protected function createCustomer(string $description = 'peter', ?string $appUserId = null): User
    {
        $user = $this->createUser($description);

        $user->linkRevenueCatCustomer($appUserId ?? "user_{$user->id}");

        return $user;
    }

    protected function apiUrl(string $path): string
    {
        return 'https://api.revenuecat.com/v2/projects/test-project-id/'.ltrim($path, '/');
    }
}
