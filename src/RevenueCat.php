<?php

namespace PeterSowah\LaravelCashierRevenueCat;

use Closure;
use DateTimeInterface;
use GuzzleHttp\Psr7\Query;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\LazyCollection;
use PeterSowah\LaravelCashierRevenueCat\Exceptions\RevenueCatException;
use Throwable;

class RevenueCat
{
    public function __construct(
        protected string $apiKey,
        protected string $projectId,
        protected string $baseUrl = 'https://api.revenuecat.com',
        protected int $retries = 0,
    ) {}

    public function listCustomers(array $params = []): array
    {
        return $this->get($this->path('customers'), $params);
    }

    public function getCustomer(string $customerId, array $params = []): array
    {
        return $this->get($this->path('customers', $customerId), $params);
    }

    public function createCustomer(string $customerId, array $attributes = []): array
    {
        return $this->post($this->path('customers'), array_merge(
            ['id' => $customerId],
            $attributes === [] ? [] : ['attributes' => $this->formatAttributes($attributes)],
        ));
    }

    public function deleteCustomer(string $customerId): array
    {
        return $this->delete($this->path('customers', $customerId));
    }

    public function listCustomerAttributes(string $customerId, array $params = []): array
    {
        return $this->get($this->path('customers', $customerId, 'attributes'), $params);
    }

    public function setCustomerAttributes(string $customerId, array $attributes): array
    {
        return $this->post($this->path('customers', $customerId, 'attributes'), [
            'attributes' => $this->formatAttributes($attributes),
        ]);
    }

    public function updateCustomer(string $customerId, array $attributes): array
    {
        return $this->setCustomerAttributes($customerId, $attributes);
    }

    public function listCustomerAliases(string $customerId, array $params = []): array
    {
        return $this->get($this->path('customers', $customerId, 'aliases'), $params);
    }

    public function listCustomerActiveEntitlements(string $customerId, array $params = []): array
    {
        return $this->get($this->path('customers', $customerId, 'active_entitlements'), $params);
    }

    public function getCustomerEntitlements(string $customerId, array $params = []): array
    {
        return $this->listCustomerActiveEntitlements($customerId, $params);
    }

    public function getUserSubscriptions(string $customerId): array
    {
        return $this->getCustomer($customerId)['active_entitlements']['items'] ?? [];
    }

    public function listCustomerSubscriptions(string $customerId, array $params = []): array
    {
        return $this->get($this->path('customers', $customerId, 'subscriptions'), $params);
    }

    public function getCustomerSubscriptions(string $customerId, array $params = []): array
    {
        return $this->listCustomerSubscriptions($customerId, $params);
    }

    public function listCustomerPurchases(string $customerId, array $params = []): array
    {
        return $this->get($this->path('customers', $customerId, 'purchases'), $params);
    }

    public function getCustomerPurchases(string $customerId, array $params = []): array
    {
        return $this->listCustomerPurchases($customerId, $params);
    }

    public function getCustomerNonSubscriptions(string $customerId, array $params = []): array
    {
        return $this->listCustomerPurchases($customerId, $params);
    }

    public function listCustomerEvents(string $customerId, array $params = []): array
    {
        return $this->get($this->path('customers', $customerId, 'events'), $params);
    }

    public function getCustomerHistory(string $customerId, array $params = []): array
    {
        return $this->listCustomerEvents($customerId, $params);
    }

    public function listCustomerInvoices(string $customerId, array $params = []): array
    {
        return $this->get($this->path('customers', $customerId, 'invoices'), $params);
    }

    public function getCustomerInvoiceUrl(string $customerId, string $invoiceId): ?string
    {
        $response = $this->send('GET', $this->path('customers', $customerId, 'invoices', $invoiceId, 'file'), redirects: false);

        return $response->header('Location') ?: null;
    }

    public function getCustomerCenterConfig(string $customerId, array $params = []): array
    {
        return $this->get($this->path('customers', $customerId, 'customer_center'), $params);
    }

    public function grantEntitlement(string $customerId, string $entitlementId, DateTimeInterface|int $expiresAt): array
    {
        return $this->post($this->path('customers', $customerId, 'actions', 'grant_entitlement'), [
            'entitlement_id' => $entitlementId,
            'expires_at' => $this->toMilliseconds($expiresAt),
        ]);
    }

    public function revokeGrantedEntitlement(string $customerId, string $entitlementId): array
    {
        return $this->post($this->path('customers', $customerId, 'actions', 'revoke_granted_entitlement'), [
            'entitlement_id' => $entitlementId,
        ]);
    }

    public function assignOffering(string $customerId, ?string $offeringId): array
    {
        return $this->post($this->path('customers', $customerId, 'actions', 'assign_offering'), [
            'offering_id' => $offeringId,
        ]);
    }

    public function restorePurchaseByOrderId(string $customerId, string $orderId): array
    {
        return $this->post($this->path('customers', $customerId, 'actions', 'restore_purchase_by_order_id'), [
            'order_id' => $orderId,
        ]);
    }

    public function transferCustomer(string $customerId, string $targetCustomerId, ?array $appIds = null): array
    {
        return $this->post($this->path('customers', $customerId, 'actions', 'transfer'), array_filter([
            'target_customer_id' => $targetCustomerId,
            'app_ids' => $appIds,
        ], fn ($value) => $value !== null));
    }

    public function listBlockedCustomers(array $params = []): array
    {
        return $this->get($this->path('customers', 'blocked_customers'), $params);
    }

    public function blockCustomer(string $customerId): array
    {
        return $this->post($this->path('customers', 'blocked_customers', $customerId));
    }

    public function unblockCustomer(string $customerId): array
    {
        return $this->delete($this->path('customers', 'blocked_customers', $customerId));
    }

    public function listCustomerVirtualCurrencies(string $customerId, array $params = []): array
    {
        return $this->get($this->path('customers', $customerId, 'virtual_currencies'), $params);
    }

    public function createVirtualCurrencyTransaction(string $customerId, array $adjustments, ?string $reference = null, array $params = []): array
    {
        return $this->post(
            $this->path('customers', $customerId, 'virtual_currencies', 'transactions'),
            array_filter(['adjustments' => $adjustments, 'reference' => $reference], fn ($value) => $value !== null),
            $params,
        );
    }

    public function updateVirtualCurrencyBalance(string $customerId, array $adjustments, ?string $reference = null, array $params = []): array
    {
        return $this->post(
            $this->path('customers', $customerId, 'virtual_currencies', 'update_balance'),
            array_filter(['adjustments' => $adjustments, 'reference' => $reference], fn ($value) => $value !== null),
            $params,
        );
    }

    public function searchSubscriptions(string $storeSubscriptionIdentifier, array $params = []): array
    {
        return $this->get($this->path('subscriptions'), array_merge($params, [
            'store_subscription_identifier' => $storeSubscriptionIdentifier,
        ]));
    }

    public function getSubscription(string $subscriptionId, array $params = []): array
    {
        return $this->get($this->path('subscriptions', $subscriptionId), $params);
    }

    public function cancelSubscription(string $subscriptionId): array
    {
        return $this->post($this->path('subscriptions', $subscriptionId, 'actions', 'cancel'));
    }

    public function refundSubscription(string $subscriptionId): array
    {
        return $this->post($this->path('subscriptions', $subscriptionId, 'actions', 'refund'));
    }

    public function extendSubscription(string $subscriptionId, int $days, ?string $reason = null): array
    {
        return $this->post($this->path('subscriptions', $subscriptionId, 'actions', 'extend'), array_filter([
            'extend_by_days' => $days,
            'extend_reason_code' => $reason,
        ], fn ($value) => $value !== null));
    }

    public function extendSubscriptionUntil(string $subscriptionId, DateTimeInterface|int $until, ?string $reason = null): array
    {
        return $this->post($this->path('subscriptions', $subscriptionId, 'actions', 'extend'), array_filter([
            'extend_until_ms' => $this->toMilliseconds($until),
            'extend_reason_code' => $reason,
        ], fn ($value) => $value !== null));
    }

    public function reissueSubscriptionRedemptionLink(string $subscriptionId, bool $sendEmail = false): array
    {
        return $this->post($this->path('subscriptions', $subscriptionId, 'actions', 'reissue_redemption_link'), [
            'send_email' => $sendEmail,
        ]);
    }

    public function getSubscriptionManagementUrl(string $subscriptionId): array
    {
        return $this->get($this->path('subscriptions', $subscriptionId, 'authenticated_management_url'));
    }

    public function listSubscriptionEntitlements(string $subscriptionId, array $params = []): array
    {
        return $this->get($this->path('subscriptions', $subscriptionId, 'entitlements'), $params);
    }

    public function listSubscriptionTransactions(string $subscriptionId, array $params = []): array
    {
        return $this->get($this->path('subscriptions', $subscriptionId, 'transactions'), $params);
    }

    public function refundSubscriptionTransaction(string $subscriptionId, string $transactionId, ?bool $revoke = null): array
    {
        return $this->post(
            $this->path('subscriptions', $subscriptionId, 'transactions', $transactionId, 'actions', 'refund'),
            array_filter(['revoke' => $revoke], fn ($value) => $value !== null),
        );
    }

    public function searchPurchases(string $storePurchaseIdentifier, array $params = []): array
    {
        return $this->get($this->path('purchases'), array_merge($params, [
            'store_purchase_identifier' => $storePurchaseIdentifier,
        ]));
    }

    public function getPurchase(string $purchaseId, array $params = []): array
    {
        return $this->get($this->path('purchases', $purchaseId), $params);
    }

    public function refundPurchase(string $purchaseId): array
    {
        return $this->post($this->path('purchases', $purchaseId, 'actions', 'refund'));
    }

    public function reissuePurchaseRedemptionLink(string $purchaseId, bool $sendEmail = false): array
    {
        return $this->post($this->path('purchases', $purchaseId, 'actions', 'reissue_redemption_link'), [
            'send_email' => $sendEmail,
        ]);
    }

    public function listPurchaseEntitlements(string $purchaseId, array $params = []): array
    {
        return $this->get($this->path('purchases', $purchaseId, 'entitlements'), $params);
    }

    public function listEntitlements(array $params = []): array
    {
        return $this->get($this->path('entitlements'), $params);
    }

    public function getEntitlement(string $entitlementId, array $params = []): array
    {
        return $this->get($this->path('entitlements', $entitlementId), $params);
    }

    public function findEntitlementByLookupKey(string $lookupKey): ?array
    {
        return $this->paginate(fn (array $params) => $this->listEntitlements($params + ['limit' => 100]))
            ->first(fn (array $entitlement) => ($entitlement['lookup_key'] ?? null) === $lookupKey);
    }

    public function createEntitlement(string $lookupKey, string $displayName): array
    {
        return $this->post($this->path('entitlements'), [
            'lookup_key' => $lookupKey,
            'display_name' => $displayName,
        ]);
    }

    public function updateEntitlement(string $entitlementId, string $displayName): array
    {
        return $this->post($this->path('entitlements', $entitlementId), [
            'display_name' => $displayName,
        ]);
    }

    public function deleteEntitlement(string $entitlementId): array
    {
        return $this->delete($this->path('entitlements', $entitlementId));
    }

    public function archiveEntitlement(string $entitlementId): array
    {
        return $this->post($this->path('entitlements', $entitlementId, 'actions', 'archive'));
    }

    public function unarchiveEntitlement(string $entitlementId): array
    {
        return $this->post($this->path('entitlements', $entitlementId, 'actions', 'unarchive'));
    }

    public function attachProductsToEntitlement(string $entitlementId, array $productIds): array
    {
        return $this->post($this->path('entitlements', $entitlementId, 'actions', 'attach_products'), [
            'product_ids' => array_values($productIds),
        ]);
    }

    public function detachProductsFromEntitlement(string $entitlementId, array $productIds): array
    {
        return $this->post($this->path('entitlements', $entitlementId, 'actions', 'detach_products'), [
            'product_ids' => array_values($productIds),
        ]);
    }

    public function listEntitlementProducts(string $entitlementId, array $params = []): array
    {
        return $this->get($this->path('entitlements', $entitlementId, 'products'), $params);
    }

    public function listOfferings(array $params = []): array
    {
        return $this->get($this->path('offerings'), $params);
    }

    public function getOfferings(array $params = []): array
    {
        return $this->listOfferings($params);
    }

    public function getOffering(string $offeringId, array $params = []): array
    {
        return $this->get($this->path('offerings', $offeringId), $params);
    }

    public function getCurrentOffering(array $params = []): ?array
    {
        return $this->paginate(fn (array $page) => $this->listOfferings($page + $params + ['limit' => 100]))
            ->first(fn (array $offering) => $offering['is_current'] ?? false);
    }

    public function createOffering(string $lookupKey, string $displayName, ?array $metadata = null): array
    {
        return $this->post($this->path('offerings'), array_filter([
            'lookup_key' => $lookupKey,
            'display_name' => $displayName,
            'metadata' => $metadata,
        ], fn ($value) => $value !== null));
    }

    public function updateOffering(string $offeringId, array $attributes): array
    {
        return $this->post($this->path('offerings', $offeringId), $attributes);
    }

    public function deleteOffering(string $offeringId): array
    {
        return $this->delete($this->path('offerings', $offeringId));
    }

    public function archiveOffering(string $offeringId): array
    {
        return $this->post($this->path('offerings', $offeringId, 'actions', 'archive'));
    }

    public function unarchiveOffering(string $offeringId, bool $unarchiveReferencedEntities = false): array
    {
        return $this->post($this->path('offerings', $offeringId, 'actions', 'unarchive'), [
            'unarchive_referenced_entities' => $unarchiveReferencedEntities,
        ]);
    }

    public function listPackages(string $offeringId, array $params = []): array
    {
        return $this->get($this->path('offerings', $offeringId, 'packages'), $params);
    }

    public function createPackage(string $offeringId, string $lookupKey, string $displayName, ?int $position = null): array
    {
        return $this->post($this->path('offerings', $offeringId, 'packages'), array_filter([
            'lookup_key' => $lookupKey,
            'display_name' => $displayName,
            'position' => $position,
        ], fn ($value) => $value !== null));
    }

    public function getPackage(string $packageId, array $params = []): array
    {
        return $this->get($this->path('packages', $packageId), $params);
    }

    public function updatePackage(string $packageId, array $attributes): array
    {
        return $this->post($this->path('packages', $packageId), $attributes);
    }

    public function deletePackage(string $packageId): array
    {
        return $this->delete($this->path('packages', $packageId));
    }

    public function attachProductsToPackage(string $packageId, array $products): array
    {
        return $this->post($this->path('packages', $packageId, 'actions', 'attach_products'), [
            'products' => array_values($products),
        ]);
    }

    public function detachProductsFromPackage(string $packageId, array $productIds): array
    {
        return $this->post($this->path('packages', $packageId, 'actions', 'detach_products'), [
            'product_ids' => array_values($productIds),
        ]);
    }

    public function listPackageProducts(string $packageId, array $params = []): array
    {
        return $this->get($this->path('packages', $packageId, 'products'), $params);
    }

    public function listProducts(array $params = []): array
    {
        return $this->get($this->path('products'), $params);
    }

    public function getProducts(array $params = []): array
    {
        return $this->listProducts($params);
    }

    public function getProduct(string $productId, array $params = []): array
    {
        return $this->get($this->path('products', $productId), $params);
    }

    public function createProduct(array $attributes): array
    {
        return $this->post($this->path('products'), $attributes);
    }

    public function updateProduct(string $productId, array $attributes): array
    {
        return $this->post($this->path('products', $productId), $attributes);
    }

    public function deleteProduct(string $productId): array
    {
        return $this->delete($this->path('products', $productId));
    }

    public function archiveProduct(string $productId): array
    {
        return $this->post($this->path('products', $productId, 'actions', 'archive'));
    }

    public function unarchiveProduct(string $productId): array
    {
        return $this->post($this->path('products', $productId, 'actions', 'unarchive'));
    }

    public function createProductInStore(string $productId, array $storeInformation): array
    {
        return $this->post($this->path('products', $productId, 'create_in_store'), [
            'store_information' => $storeInformation,
        ]);
    }

    public function listVirtualCurrencies(array $params = []): array
    {
        return $this->get($this->path('virtual_currencies'), $params);
    }

    public function getVirtualCurrency(string $code): array
    {
        return $this->get($this->path('virtual_currencies', $code));
    }

    public function createVirtualCurrency(array $attributes): array
    {
        return $this->post($this->path('virtual_currencies'), $attributes);
    }

    public function updateVirtualCurrency(string $code, array $attributes): array
    {
        return $this->post($this->path('virtual_currencies', $code), $attributes);
    }

    public function deleteVirtualCurrency(string $code): array
    {
        return $this->delete($this->path('virtual_currencies', $code));
    }

    public function archiveVirtualCurrency(string $code): array
    {
        return $this->post($this->path('virtual_currencies', $code, 'actions', 'archive'));
    }

    public function unarchiveVirtualCurrency(string $code): array
    {
        return $this->post($this->path('virtual_currencies', $code, 'actions', 'unarchive'));
    }

    public function getOverviewMetrics(array $params = []): array
    {
        return $this->get($this->path('metrics', 'overview'), $params);
    }

    public function getChart(string $chartName, array $params = []): array
    {
        return $this->get($this->path('charts', $chartName), $params);
    }

    public function getChartOptions(string $chartName, array $params = []): array
    {
        return $this->get($this->path('charts', $chartName, 'options'), $params);
    }

    public function getSubscriptionName(array $data): string
    {
        if (isset($data['entitlement_ids']) && is_array($data['entitlement_ids'])) {
            return $data['entitlement_ids'][0] ?? '';
        }

        return $data['identifier'] ?? $data['entitlement_id'] ?? $data['lookup_key'] ?? '';
    }

    public function paginate(Closure $request): LazyCollection
    {
        return LazyCollection::make(function () use ($request) {
            $params = [];

            do {
                $page = $request($params);

                foreach ($page['items'] ?? [] as $item) {
                    yield $item;
                }

                parse_str((string) parse_url($page['next_page'] ?? '', PHP_URL_QUERY), $query);

                $params = isset($query['starting_after']) ? ['starting_after' => $query['starting_after']] : [];
            } while ($params !== []);
        });
    }

    public function request(string $method, string $path, array $query = [], ?array $payload = null): array
    {
        return $this->send($method, $this->path(...explode('/', trim($path, '/'))), $query, $payload)->json() ?? [];
    }

    protected function get(string $path, array $query = []): array
    {
        return $this->send('GET', $path, $query)->json() ?? [];
    }

    protected function post(string $path, array $payload = [], array $query = []): array
    {
        return $this->send('POST', $path, $query, $payload)->json() ?? [];
    }

    protected function delete(string $path): array
    {
        return $this->send('DELETE', $path)->json() ?? [];
    }

    protected function send(string $method, string $path, array $query = [], ?array $payload = null, bool $redirects = true): Response
    {
        $options = array_filter([
            'query' => $query === [] ? null : $this->buildQuery($query),
            'json' => $method === 'GET' || $method === 'DELETE' ? null : (object) ($payload ?? []),
        ], fn ($value) => $value !== null);

        try {
            $response = $this->http($method, $redirects)->send($method, $path, $options);
        } catch (ConnectionException $e) {
            throw new RevenueCatException($e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            throw RevenueCatException::fromResponse($response);
        }

        return $response;
    }

    protected function http(string $method, bool $redirects = true): PendingRequest
    {
        $request = Http::baseUrl(rtrim($this->baseUrl, '/').'/v2')
            ->withToken($this->apiKey)
            ->acceptJson()
            ->withHeaders(['X-Platform' => 'laravel'])
            ->retry(
                $this->retries + 1,
                fn (int $attempt, ?Throwable $e) => $this->retryDelay($attempt, $e),
                fn (?Throwable $e) => $this->shouldRetry($method, $e),
                throw: false,
            );

        return $redirects ? $request : $request->withoutRedirecting();
    }

    protected function shouldRetry(string $method, ?Throwable $e): bool
    {
        if ($e instanceof ConnectionException) {
            return in_array($method, ['GET', 'DELETE'], true);
        }

        if (! $e instanceof RequestException) {
            return false;
        }

        return $e->response->status() === 429
            || ($e->response->serverError() && in_array($method, ['GET', 'DELETE'], true));
    }

    protected function retryDelay(int $attempt, ?Throwable $e): int
    {
        if ($e instanceof RequestException && is_numeric($retryAfter = $e->response->header('Retry-After'))) {
            return (int) $retryAfter * 1000;
        }

        return min(100 * (2 ** $attempt), 5000);
    }

    protected function path(string ...$segments): string
    {
        $segments = array_map('rawurlencode', ['projects', $this->projectId, ...$segments]);

        return implode('/', $segments);
    }

    protected function buildQuery(array $query): string
    {
        $query = array_map(fn ($value) => is_bool($value) ? ($value ? 'true' : 'false') : $value, $query);

        return Query::build(array_filter($query, fn ($value) => $value !== null));
    }

    protected function formatAttributes(array $attributes): array
    {
        if (array_is_list($attributes)) {
            return $attributes;
        }

        return collect($attributes)
            ->map(fn ($value, $name) => ['name' => $name, 'value' => $value])
            ->values()
            ->all();
    }

    protected function toMilliseconds(DateTimeInterface|int $time): int
    {
        return $time instanceof DateTimeInterface
            ? (int) $time->format('Uv')
            : $time;
    }
}
