<?php

namespace PeterSowah\LaravelCashierRevenueCat\Tests;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use PeterSowah\LaravelCashierRevenueCat\Enums\SubscriptionStatus;
use PeterSowah\LaravelCashierRevenueCat\Events\SubscriptionCanceled;
use PeterSowah\LaravelCashierRevenueCat\Events\SubscriptionCreated;
use PeterSowah\LaravelCashierRevenueCat\Events\SubscriptionExpired;
use PeterSowah\LaravelCashierRevenueCat\Events\SubscriptionUpdated;
use PeterSowah\LaravelCashierRevenueCat\Events\WebhookHandled;
use PeterSowah\LaravelCashierRevenueCat\Events\WebhookReceived;
use PeterSowah\LaravelCashierRevenueCat\Http\Controllers\RevenueCatWebhookController;
use PHPUnit\Framework\Attributes\Test;

class WebhookTest extends TestCase
{
    #[Test]
    public function it_rejects_webhooks_with_an_invalid_authorization_header()
    {
        $this->postJson(route('cashier-revenue-cat.webhook'), $this->payload('TEST'), ['Authorization' => 'Bearer invalid'])
            ->assertForbidden();
    }

    #[Test]
    public function it_rejects_webhooks_without_an_authorization_header()
    {
        $this->postJson(route('cashier-revenue-cat.webhook'), $this->payload('TEST'))
            ->assertForbidden();
    }

    #[Test]
    public function it_rejects_webhooks_when_no_secret_is_configured()
    {
        config()->set('cashier-revenue-cat.webhook.secret', null);

        $this->postJson(route('cashier-revenue-cat.webhook'), $this->payload('TEST'), ['Authorization' => 'Bearer '])
            ->assertForbidden();
    }

    #[Test]
    public function it_accepts_the_raw_authorization_value()
    {
        Event::fake();

        $this->postJson(route('cashier-revenue-cat.webhook'), $this->payload('TEST'), ['Authorization' => 'test-webhook-secret'])
            ->assertOk();

        Event::assertDispatched(WebhookReceived::class);
        Event::assertNotDispatched(WebhookHandled::class);
    }

    #[Test]
    public function it_creates_a_subscription_on_initial_purchase()
    {
        Event::fake();

        $user = $this->createCustomer();

        $this->sendWebhook($this->payload('INITIAL_PURCHASE', [
            'app_user_id' => 'user_1',
            'period_type' => 'TRIAL',
        ]))->assertOk();

        $subscription = $user->subscription('premium');

        $this->assertNotNull($subscription);
        $this->assertSame('1000000123', $subscription->store_subscription_id);
        $this->assertSame('premium_monthly', $subscription->product_id);
        $this->assertSame(SubscriptionStatus::TRIAL, $subscription->status);
        $this->assertSame('APP_STORE', $subscription->store);
        $this->assertSame('PRODUCTION', $subscription->environment);
        $this->assertSame('9.99', $subscription->price);
        $this->assertSame('USD', $subscription->currency);
        $this->assertTrue($subscription->onTrial());
        $this->assertTrue($user->subscribed('premium'));
        $this->assertTrue($user->subscribedToProduct('premium_monthly'));
        $this->assertTrue($user->onTrial('premium'));

        Event::assertDispatched(SubscriptionCreated::class, fn ($event) => $event->billable->is($user));
        Event::assertDispatched(WebhookHandled::class);
    }

    #[Test]
    public function it_finds_the_billable_through_aliases()
    {
        Event::fake();

        $user = $this->createCustomer();

        $this->sendWebhook($this->payload('INITIAL_PURCHASE', [
            'app_user_id' => '$RCAnonymousID:abc',
            'original_app_user_id' => '$RCAnonymousID:abc',
            'aliases' => ['$RCAnonymousID:abc', 'user_1'],
        ]));

        $this->assertTrue($user->subscribed());
    }

    #[Test]
    public function it_ignores_events_for_unknown_customers()
    {
        Event::fake();

        $this->sendWebhook($this->payload('INITIAL_PURCHASE', ['app_user_id' => 'unknown']))->assertOk();

        Event::assertNotDispatched(SubscriptionCreated::class);
    }

    #[Test]
    public function it_updates_the_subscription_on_renewal()
    {
        Event::fake();

        $user = $this->createCustomer();

        $this->sendWebhook($this->payload('INITIAL_PURCHASE', ['app_user_id' => 'user_1']));
        $this->sendWebhook($this->payload('CANCELLATION', ['app_user_id' => 'user_1']));
        $this->sendWebhook($this->payload('RENEWAL', [
            'app_user_id' => 'user_1',
            'expiration_at_ms' => 1767225600000,
        ]));

        $subscription = $user->subscription();

        $this->assertSame(1, $user->subscriptions()->count());
        $this->assertSame(SubscriptionStatus::ACTIVE, $subscription->status);
        $this->assertNull($subscription->canceled_at);
        $this->assertSame(1767225600, $subscription->current_period_ended_at->getTimestamp());

        Event::assertDispatched(SubscriptionUpdated::class);
    }

    #[Test]
    public function it_cancels_the_subscription()
    {
        Event::fake();

        $user = $this->createCustomer();

        $this->sendWebhook($this->payload('INITIAL_PURCHASE', ['app_user_id' => 'user_1']));
        $this->sendWebhook($this->payload('CANCELLATION', [
            'app_user_id' => 'user_1',
            'cancel_reason' => 'UNSUBSCRIBE',
            'expiration_at_ms' => now()->addWeek()->getTimestampMs(),
        ]));

        $subscription = $user->subscription();

        $this->assertSame(SubscriptionStatus::CANCELED, $subscription->status);
        $this->assertTrue($subscription->canceled());
        $this->assertTrue($subscription->onGracePeriod());
        $this->assertTrue($subscription->valid());

        Event::assertDispatched(SubscriptionCanceled::class);
    }

    #[Test]
    public function it_expires_the_subscription()
    {
        Event::fake();

        $user = $this->createCustomer();

        $this->sendWebhook($this->payload('INITIAL_PURCHASE', ['app_user_id' => 'user_1']));
        $this->sendWebhook($this->payload('EXPIRATION', [
            'app_user_id' => 'user_1',
            'expiration_at_ms' => now()->subMinute()->getTimestampMs(),
        ]));

        $subscription = $user->subscription();

        $this->assertSame(SubscriptionStatus::EXPIRED, $subscription->status);
        $this->assertTrue($subscription->ended());
        $this->assertFalse($user->subscribed());

        Event::assertDispatched(SubscriptionExpired::class);
    }

    #[Test]
    public function it_transfers_subscriptions_between_customers()
    {
        Event::fake();

        $from = $this->createCustomer('from');
        $to = $this->createCustomer('to');

        $this->sendWebhook($this->payload('INITIAL_PURCHASE', ['app_user_id' => "user_{$from->id}"]));
        $this->sendWebhook($this->payload('TRANSFER', [
            'transferred_from' => ["user_{$from->id}"],
            'transferred_to' => ["user_{$to->id}"],
        ]));

        $this->assertFalse($from->fresh()->subscribed());
        $this->assertTrue($to->fresh()->subscribed());
    }

    #[Test]
    public function the_legacy_controller_verifies_authorization_on_custom_routes()
    {
        Route::post('custom/revenuecat', [RevenueCatWebhookController::class, 'handleWebhook']);

        $this->postJson('custom/revenuecat', $this->payload('TEST'), ['Authorization' => 'Bearer invalid'])
            ->assertForbidden();

        $this->postJson('custom/revenuecat', $this->payload('TEST'), ['Authorization' => 'Bearer test-webhook-secret'])
            ->assertOk();
    }

    #[Test]
    public function a_scheduled_pause_keeps_access_until_expiration()
    {
        Event::fake();

        $user = $this->createCustomer();

        $this->sendWebhook($this->payload('INITIAL_PURCHASE'));
        $this->sendWebhook($this->payload('SUBSCRIPTION_PAUSED', ['event_timestamp_ms' => now()->addSecond()->getTimestampMs()]));

        $subscription = $user->subscription();

        $this->assertSame(SubscriptionStatus::ACTIVE, $subscription->status);
        $this->assertNotNull($subscription->paused_at);
        $this->assertTrue($user->subscribed());
    }

    #[Test]
    public function extending_a_canceled_subscription_moves_its_end_date()
    {
        Event::fake();

        $user = $this->createCustomer();
        $extendedUntil = now()->addMonths(2)->startOfSecond();

        $this->sendWebhook($this->payload('INITIAL_PURCHASE'));
        $this->sendWebhook($this->payload('CANCELLATION', ['event_timestamp_ms' => now()->addSecond()->getTimestampMs()]));
        $this->sendWebhook($this->payload('SUBSCRIPTION_EXTENDED', [
            'event_timestamp_ms' => now()->addSeconds(2)->getTimestampMs(),
            'expiration_at_ms' => $extendedUntil->getTimestampMs(),
        ]));

        $subscription = $user->subscription();

        $this->assertTrue($subscription->canceled());
        $this->assertTrue($subscription->ended_at->equalTo($extendedUntil));
    }

    #[Test]
    public function stale_events_are_ignored()
    {
        Event::fake();

        $user = $this->createCustomer();

        $this->sendWebhook($this->payload('INITIAL_PURCHASE', ['event_timestamp_ms' => now()->subMinutes(10)->getTimestampMs()]));
        $this->sendWebhook($this->payload('EXPIRATION', [
            'event_timestamp_ms' => now()->getTimestampMs(),
            'expiration_at_ms' => now()->subMinute()->getTimestampMs(),
        ]));
        $this->sendWebhook($this->payload('RENEWAL', ['event_timestamp_ms' => now()->subMinutes(5)->getTimestampMs()]));

        $this->assertSame(SubscriptionStatus::EXPIRED, $user->subscription()->status);
        $this->assertFalse($user->subscribed());
    }

    #[Test]
    public function transferring_to_an_unlinked_customer_expires_the_source()
    {
        Event::fake();

        $from = $this->createCustomer();

        $this->sendWebhook($this->payload('INITIAL_PURCHASE'));
        $this->sendWebhook($this->payload('TRANSFER', [
            'transferred_from' => ['user_1'],
            'transferred_to' => ['unlinked'],
        ]));

        $this->assertFalse($from->fresh()->subscribed());

        Event::assertDispatched(SubscriptionExpired::class);
    }

    #[Test]
    public function the_first_webhook_adopts_a_legacy_subscription_row()
    {
        Event::fake();

        $user = $this->createCustomer();

        $user->subscriptions()->create([
            'name' => 'premium',
            'product_id' => 'premium_monthly',
            'status' => SubscriptionStatus::ACTIVE,
        ]);

        $this->sendWebhook($this->payload('RENEWAL'));

        $this->assertSame(1, $user->subscriptions()->count());
        $this->assertSame('1000000123', $user->subscription()->store_subscription_id);
    }

    protected function sendWebhook(array $payload)
    {
        return $this->postJson(route('cashier-revenue-cat.webhook'), $payload, [
            'Authorization' => 'Bearer test-webhook-secret',
        ]);
    }

    protected function payload(string $type, array $event = []): array
    {
        return [
            'api_version' => '1.0',
            'event' => array_merge([
                'id' => 'evt_'.uniqid(),
                'type' => $type,
                'app_user_id' => 'user_1',
                'original_app_user_id' => 'user_1',
                'aliases' => [],
                'entitlement_ids' => ['premium'],
                'product_id' => 'premium_monthly',
                'period_type' => 'NORMAL',
                'purchased_at_ms' => now()->getTimestampMs(),
                'expiration_at_ms' => now()->addMonth()->getTimestampMs(),
                'event_timestamp_ms' => now()->getTimestampMs(),
                'environment' => 'PRODUCTION',
                'store' => 'APP_STORE',
                'transaction_id' => '1000000456',
                'original_transaction_id' => '1000000123',
                'price' => 9.99,
                'price_in_purchased_currency' => 9.99,
                'currency' => 'USD',
            ], $event),
        ];
    }
}
