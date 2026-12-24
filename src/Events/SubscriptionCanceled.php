<?php

namespace PeterSowah\LaravelCashierRevenueCat\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use PeterSowah\LaravelCashierRevenueCat\Models\Subscription;

class SubscriptionCanceled
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Model $billable,
        public Subscription $subscription,
        public array $payload,
    ) {}
}
