<?php

namespace PeterSowah\LaravelCashierRevenueCat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use PeterSowah\LaravelCashierRevenueCat\Cashier;
use RuntimeException;

/**
 * @property string $revenuecat_id
 * @property string $billable_type
 * @property int|string $billable_id
 * @property string|null $email
 * @property string|null $display_name
 * @property string|null $phone_number
 * @property array|null $metadata
 * @property-read Model|null $billable
 */
class Customer extends Model
{
    protected $guarded = [];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function getTable(): string
    {
        return config('cashier-revenue-cat.database.customers_table', 'customers');
    }

    public function billable(): MorphTo
    {
        return $this->morphTo();
    }

    public function asRevenueCatCustomer(array $params = []): array
    {
        return Cashier::api()->getCustomer($this->revenuecat_id, $params);
    }

    protected static function booted(): void
    {
        static::creating(function (Customer $customer) {
            $exists = static::query()
                ->where('billable_type', $customer->billable_type)
                ->where('billable_id', $customer->billable_id)
                ->exists();

            if ($exists) {
                throw new RuntimeException('A customer already exists for this billable model.');
            }
        });
    }
}
