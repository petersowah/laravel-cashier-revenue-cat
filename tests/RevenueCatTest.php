<?php

namespace PeterSowah\LaravelCashierRevenueCat\Tests;

use Carbon\Carbon;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PeterSowah\LaravelCashierRevenueCat\Exceptions\RevenueCatException;
use PeterSowah\LaravelCashierRevenueCat\Facades\RevenueCat;
use PeterSowah\LaravelCashierRevenueCat\RevenueCat as RevenueCatClient;
use PHPUnit\Framework\Attributes\Test;

class RevenueCatTest extends TestCase
{
    #[Test]
    public function it_gets_a_customer_with_expanded_fields()
    {
        Http::fake([
            $this->apiUrl('customers/*') => Http::response(['object' => 'customer', 'id' => 'user_1']),
        ]);

        $customer = RevenueCat::getCustomer('user_1', ['expand' => ['attributes']]);

        $this->assertSame('user_1', $customer['id']);

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === $this->apiUrl('customers/user_1?expand=attributes')
            && $request->hasHeader('Authorization', 'Bearer test-api-key'));
    }

    #[Test]
    public function it_url_encodes_path_segments()
    {
        Http::fake(['*' => Http::response(['id' => '$RCAnonymousID:abc'])]);

        RevenueCat::getCustomer('$RCAnonymousID:abc');

        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('customers/%24RCAnonymousID%3Aabc'));
    }

    #[Test]
    public function it_creates_a_customer_with_attributes()
    {
        Http::fake(['*' => Http::response(['object' => 'customer', 'id' => 'user_1'], 201)]);

        RevenueCat::createCustomer('user_1', ['$email' => 'peter@example.com']);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === $this->apiUrl('customers')
            && $request->data() === [
                'id' => 'user_1',
                'attributes' => [['name' => '$email', 'value' => 'peter@example.com']],
            ]);
    }

    #[Test]
    public function it_keeps_a_customer_id_of_zero()
    {
        Http::fake(['*' => Http::response(['object' => 'customer', 'id' => '0'], 201)]);

        RevenueCat::createCustomer('0');

        Http::assertSent(fn (Request $request) => $request->data() === ['id' => '0']);
    }

    #[Test]
    public function it_sets_customer_attributes()
    {
        Http::fake(['*' => Http::response(['object' => 'list', 'items' => []])]);

        RevenueCat::setCustomerAttributes('user_1', ['$displayName' => 'Peter']);

        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('customers/user_1/attributes')
            && $request['attributes'] === [['name' => '$displayName', 'value' => 'Peter']]);
    }

    #[Test]
    public function it_lists_customer_resources()
    {
        Http::fake(['*' => Http::response(['object' => 'list', 'items' => []])]);

        RevenueCat::listCustomerActiveEntitlements('user_1');
        RevenueCat::listCustomerSubscriptions('user_1', ['environment' => 'production']);
        RevenueCat::listCustomerPurchases('user_1');
        RevenueCat::listCustomerEvents('user_1', ['limit' => 5]);
        RevenueCat::listCustomerAliases('user_1');
        RevenueCat::listCustomerInvoices('user_1');
        RevenueCat::listCustomerVirtualCurrencies('user_1', ['include_empty_balances' => true]);

        $urls = Http::recorded()->map(fn ($pair) => $pair[0]->url())->all();

        $this->assertSame([
            $this->apiUrl('customers/user_1/active_entitlements'),
            $this->apiUrl('customers/user_1/subscriptions?environment=production'),
            $this->apiUrl('customers/user_1/purchases'),
            $this->apiUrl('customers/user_1/events?limit=5'),
            $this->apiUrl('customers/user_1/aliases'),
            $this->apiUrl('customers/user_1/invoices'),
            $this->apiUrl('customers/user_1/virtual_currencies?include_empty_balances=true'),
        ], $urls);
    }

    #[Test]
    public function it_grants_and_revokes_entitlements()
    {
        Carbon::setTestNow('2026-01-01 00:00:00');

        Http::fake(['*' => Http::response(['object' => 'customer', 'id' => 'user_1'])]);

        RevenueCat::grantEntitlement('user_1', 'entl123', now()->addDays(7));
        RevenueCat::revokeGrantedEntitlement('user_1', 'entl123');

        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('customers/user_1/actions/grant_entitlement')
            && $request->data() === ['entitlement_id' => 'entl123', 'expires_at' => 1767830400000]);

        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('customers/user_1/actions/revoke_granted_entitlement')
            && $request->data() === ['entitlement_id' => 'entl123']);
    }

    #[Test]
    public function it_manages_subscriptions()
    {
        Http::fake(['*' => Http::response(['object' => 'subscription', 'id' => 'sub123'])]);

        RevenueCat::searchSubscriptions('1000000123');
        RevenueCat::cancelSubscription('sub123');
        RevenueCat::refundSubscription('sub123');
        RevenueCat::extendSubscription('sub123', 7, 'service_issue');
        RevenueCat::refundSubscriptionTransaction('sub123', 'tx1', revoke: true);

        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('subscriptions?store_subscription_identifier=1000000123'));
        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('subscriptions/sub123/actions/cancel') && $request->method() === 'POST');
        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('subscriptions/sub123/actions/refund'));
        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('subscriptions/sub123/actions/extend')
            && $request->data() === ['extend_by_days' => 7, 'extend_reason_code' => 'service_issue']);
        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('subscriptions/sub123/transactions/tx1/actions/refund')
            && $request->data() === ['revoke' => true]);
    }

    #[Test]
    public function it_manages_catalog_resources()
    {
        Http::fake(['*' => Http::response(['object' => 'list', 'items' => []])]);

        RevenueCat::createEntitlement('premium', 'Premium');
        RevenueCat::attachProductsToEntitlement('entl1', ['prod1']);
        RevenueCat::createOffering('default', 'Default');
        RevenueCat::createPackage('ofrng1', '$rc_monthly', 'Monthly', 1);
        RevenueCat::listProducts(['app_id' => 'app1']);

        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('entitlements')
            && $request->data() === ['lookup_key' => 'premium', 'display_name' => 'Premium']);
        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('entitlements/entl1/actions/attach_products')
            && $request->data() === ['product_ids' => ['prod1']]);
        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('offerings')
            && $request->data() === ['lookup_key' => 'default', 'display_name' => 'Default']);
        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('offerings/ofrng1/packages')
            && $request->data() === ['lookup_key' => '$rc_monthly', 'display_name' => 'Monthly', 'position' => 1]);
        Http::assertSent(fn (Request $request) => $request->url() === $this->apiUrl('products?app_id=app1'));
    }

    #[Test]
    public function it_finds_the_current_offering_across_pages()
    {
        Http::fake([
            $this->apiUrl('offerings?limit=100') => Http::response([
                'object' => 'list',
                'items' => [['id' => 'ofrng1', 'is_current' => false]],
                'next_page' => '/v2/projects/test-project-id/offerings?starting_after=ofrng1',
            ]),
            $this->apiUrl('offerings?starting_after=ofrng1&limit=100') => Http::response([
                'object' => 'list',
                'items' => [['id' => 'ofrng2', 'is_current' => true]],
            ]),
        ]);

        $this->assertSame('ofrng2', RevenueCat::getCurrentOffering()['id']);
    }

    #[Test]
    public function it_paginates_lazily()
    {
        Http::fake([
            $this->apiUrl('customers') => Http::response([
                'items' => [['id' => 'a'], ['id' => 'b']],
                'next_page' => '/v2/projects/test-project-id/customers?starting_after=b',
            ]),
            $this->apiUrl('customers?starting_after=b') => Http::response([
                'items' => [['id' => 'c']],
            ]),
        ]);

        $ids = RevenueCat::paginate(fn (array $params) => RevenueCat::listCustomers($params))->pluck('id')->all();

        $this->assertSame(['a', 'b', 'c'], $ids);
    }

    #[Test]
    public function it_returns_the_invoice_download_url()
    {
        Http::fake(['*' => Http::response('', 302, ['Location' => 'https://files.revenuecat.com/invoice.pdf'])]);

        $this->assertSame(
            'https://files.revenuecat.com/invoice.pdf',
            RevenueCat::getCustomerInvoiceUrl('user_1', 'inv1'),
        );
    }

    #[Test]
    public function it_throws_detailed_exceptions()
    {
        Http::fake(['*' => Http::response([
            'type' => 'parameter_error',
            'param' => 'customer_id',
            'message' => 'id is too long',
            'retryable' => false,
            'doc_url' => 'https://errors.rev.cat/parameter-error',
        ], 400)]);

        try {
            app(RevenueCatClient::class)->getCustomer('user_1');

            $this->fail('Expected exception was not thrown.');
        } catch (RevenueCatException $e) {
            $this->assertSame('id is too long', $e->getMessage());
            $this->assertSame(400, $e->getStatusCode());
            $this->assertSame('parameter_error', $e->getErrorType());
            $this->assertSame('customer_id', $e->getParam());
            $this->assertFalse($e->isRetryable());
        }
    }

    #[Test]
    public function it_retries_rate_limited_requests()
    {
        config()->set('cashier-revenue-cat.api.retries', 1);
        $this->app->forgetInstance(RevenueCatClient::class);
        RevenueCat::clearResolvedInstances();

        Http::fake(['*' => Http::sequence()
            ->push(['type' => 'rate_limit_error', 'backoff_ms' => 0], 429, ['Retry-After' => '0'])
            ->push(['object' => 'customer', 'id' => 'user_1'])]);

        $this->assertSame('user_1', RevenueCat::getCustomer('user_1')['id']);

        Http::assertSentCount(2);
    }

    #[Test]
    public function it_does_not_retry_failed_writes_on_server_errors()
    {
        config()->set('cashier-revenue-cat.api.retries', 2);
        $this->app->forgetInstance(RevenueCatClient::class);
        RevenueCat::clearResolvedInstances();

        Http::fake(['*' => Http::response(['message' => 'boom'], 500)]);

        try {
            app(RevenueCatClient::class)->refundSubscription('sub123');

            $this->fail('Expected exception was not thrown.');
        } catch (RevenueCatException $e) {
            $this->assertSame(500, $e->getStatusCode());
        }

        Http::assertSentCount(1);
    }

    #[Test]
    public function it_gets_subscription_name_from_webhook_events_and_entitlements()
    {
        $this->assertSame('pro', RevenueCat::getSubscriptionName(['entitlement_ids' => ['pro']]));
        $this->assertSame('premium', RevenueCat::getSubscriptionName(['identifier' => 'premium']));
        $this->assertSame('premium', RevenueCat::getSubscriptionName(['lookup_key' => 'premium']));
        $this->assertSame('', RevenueCat::getSubscriptionName(['product_id' => 'pro_monthly']));
    }
}
