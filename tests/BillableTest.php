<?php

namespace PeterSowah\LaravelCashierRevenueCat\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PeterSowah\LaravelCashierRevenueCat\Enums\SubscriptionStatus;
use PeterSowah\LaravelCashierRevenueCat\Exceptions\CustomerAlreadyCreated;
use PeterSowah\LaravelCashierRevenueCat\Exceptions\InvalidCustomer;
use PeterSowah\LaravelCashierRevenueCat\Models\Subscription;
use PeterSowah\LaravelCashierRevenueCat\Tests\Fixtures\User;
use PHPUnit\Framework\Attributes\Test;

class BillableTest extends TestCase
{
    #[Test]
    public function it_creates_a_revenuecat_customer()
    {
        Http::fake(['*' => Http::response(['object' => 'customer', 'id' => 'user_1'], 201)]);

        $user = $this->createUser();

        $customer = $user->createAsRevenueCatCustomer(['$email' => 'peter@example.com']);

        $this->assertSame('user_1', $customer->revenuecat_id);
        $this->assertSame('user_1', $user->revenueCatId());
        $this->assertTrue($user->hasRevenueCatId());

        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('customers')
            && $request['id'] === 'user_1');
    }

    #[Test]
    public function it_cannot_create_a_customer_twice()
    {
        $user = $this->createCustomer();

        $this->expectException(CustomerAlreadyCreated::class);

        $user->createAsRevenueCatCustomer();
    }

    #[Test]
    public function it_links_an_existing_revenuecat_customer_on_conflict()
    {
        Http::fake(['*' => Http::response(['type' => 'resource_already_exists', 'message' => 'exists'], 409)]);

        $user = $this->createUser();

        $this->assertSame('user_1', $user->createOrGetRevenueCatCustomer()->revenuecat_id);
    }

    #[Test]
    public function it_requires_a_customer_for_remote_operations()
    {
        $this->expectException(InvalidCustomer::class);

        $this->createUser()->asRevenueCatCustomer();
    }

    #[Test]
    public function it_checks_entitlements_by_id_and_lookup_key()
    {
        Http::fake([
            $this->apiUrl('customers/user_1/active_entitlements') => Http::response([
                'object' => 'list',
                'items' => [
                    ['object' => 'customer.active_entitlement', 'entitlement_id' => 'entl1', 'expires_at' => null],
                    ['object' => 'customer.active_entitlement', 'entitlement_id' => 'entl2', 'expires_at' => now()->subDay()->getTimestampMs()],
                ],
            ]),
            $this->apiUrl('entitlements*') => Http::response([
                'object' => 'list',
                'items' => [
                    ['id' => 'entl1', 'lookup_key' => 'premium'],
                    ['id' => 'entl2', 'lookup_key' => 'legacy'],
                ],
            ]),
        ]);

        $user = $this->createCustomer();

        $this->assertTrue($user->hasEntitlement('entl1'));
        $this->assertTrue($user->hasEntitlement('premium'));
        $this->assertFalse($user->hasEntitlement('legacy'));
        $this->assertFalse($user->hasEntitlement('missing'));
        $this->assertSame(['entl1'], $user->entitlements()->keys()->all());
    }

    #[Test]
    public function it_grants_entitlements_by_lookup_key()
    {
        Http::fake([
            $this->apiUrl('entitlements*') => Http::response(['items' => [['id' => 'entl1', 'lookup_key' => 'premium']]]),
            $this->apiUrl('customers/*') => Http::response(['object' => 'customer', 'id' => 'user_1']),
        ]);

        $this->createCustomer()->grantEntitlement('premium', now()->addMonth());

        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('customers/user_1/actions/grant_entitlement')
            && $request['entitlement_id'] === 'entl1');
    }

    #[Test]
    public function it_reads_virtual_currency_balances()
    {
        Http::fake([
            $this->apiUrl('customers/user_1/virtual_currencies*') => Http::response([
                'items' => [['currency_code' => 'GLD', 'balance' => 150]],
            ]),
        ]);

        $user = $this->createCustomer();

        $this->assertSame(['GLD' => 150], $user->virtualCurrencyBalances()->all());
        $this->assertSame(150, $user->virtualCurrencyBalance('GLD'));
        $this->assertSame(0, $user->virtualCurrencyBalance('SLV'));
    }

    #[Test]
    public function it_debits_virtual_currency()
    {
        Http::fake(['*' => Http::response(['items' => []])]);

        $this->createCustomer()->debitVirtualCurrency('GLD', 20, 'order-1');

        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('customers/user_1/virtual_currencies/transactions')
            && $request->data() === ['adjustments' => ['GLD' => -20], 'reference' => 'order-1']);
    }

    #[Test]
    public function it_cancels_a_subscription_in_revenuecat()
    {
        Http::fake([
            $this->apiUrl('subscriptions?store_subscription_identifier=1000000123') => Http::response([
                'items' => [['id' => 'sub123']],
            ]),
            $this->apiUrl('subscriptions/sub123/actions/cancel') => Http::response([
                'id' => 'sub123',
                'ends_at' => now()->addWeek()->getTimestampMs(),
            ]),
        ]);

        $user = $this->createCustomer();

        $user->subscriptions()->create([
            'name' => 'premium',
            'store_subscription_id' => '1000000123',
            'product_id' => 'premium_monthly',
            'status' => SubscriptionStatus::ACTIVE,
        ]);

        $subscription = $user->subscription('premium');

        $subscription->cancel();

        $this->assertSame('sub123', $subscription->revenuecat_id);
        $this->assertSame(SubscriptionStatus::CANCELED, $subscription->status);
        $this->assertTrue($subscription->onGracePeriod());
        $this->assertTrue($user->fresh()->subscribed('premium'));
    }

    #[Test]
    public function subscription_names_and_products_of_zero_are_matched_exactly()
    {
        $user = $this->createCustomer();

        $user->subscriptions()->create(['name' => 'premium', 'product_id' => 'premium_monthly', 'status' => SubscriptionStatus::ACTIVE]);

        $this->assertNull($user->subscription('0'));
        $this->assertFalse($user->subscribed('premium', '0'));
        $this->assertTrue($user->subscribed('premium', 'premium_monthly'));
    }

    #[Test]
    public function expired_trials_are_not_valid()
    {
        $user = $this->createCustomer();

        $user->subscriptions()->create([
            'name' => 'premium',
            'status' => SubscriptionStatus::TRIAL,
            'trial_ended_at' => now()->addWeek(),
        ]);

        $user->subscription()->markAsExpired();

        $this->assertFalse($user->fresh()->subscribed());
    }

    #[Test]
    public function an_elapsed_grace_period_ends_the_subscription()
    {
        $user = $this->createCustomer();

        $user->subscriptions()->create([
            'name' => 'premium',
            'status' => SubscriptionStatus::GRACE_PERIOD,
            'ended_at' => now()->subMinute(),
        ]);

        $this->assertTrue($user->subscription()->ended());
        $this->assertFalse($user->subscribed());
        $this->assertFalse($user->hasActiveSubscription());
        $this->assertSame(0, Subscription::query()->active()->count());
        $this->assertSame(1, Subscription::query()->ended()->count());
    }

    #[Test]
    public function syncing_reconciles_renewal_and_trial_state()
    {
        Http::fake([
            $this->apiUrl('subscriptions/sub123') => Http::response([
                'id' => 'sub123',
                'status' => 'trialing',
                'auto_renewal_status' => 'will_renew',
                'current_period_starts_at' => now()->subDay()->getTimestampMs(),
                'current_period_ends_at' => now()->addWeek()->getTimestampMs(),
            ]),
        ]);

        $user = $this->createCustomer();

        $user->subscriptions()->create([
            'name' => 'premium',
            'revenuecat_id' => 'sub123',
            'status' => SubscriptionStatus::CANCELED,
            'canceled_at' => now()->subDay(),
            'ended_at' => now()->addDay(),
        ]);

        $subscription = $user->subscription()->syncRevenueCatStatus();

        $this->assertSame(SubscriptionStatus::TRIAL, $subscription->status);
        $this->assertFalse($subscription->canceled());
        $this->assertTrue($subscription->onTrial());
    }

    #[Test]
    public function the_fixture_uses_a_custom_app_user_id()
    {
        $user = User::create(['name' => 'Taylor', 'email' => 'taylor@example.com']);

        $this->assertSame("user_{$user->id}", $user->revenueCatAppUserId());
    }
}
