<?php

namespace PeterSowah\LaravelCashierRevenueCat\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;
use PeterSowah\LaravelCashierRevenueCat\Concerns\Billable;

class User extends Authenticatable
{
    use Billable;

    protected $guarded = [];

    public function revenueCatAppUserId(): string
    {
        return "user_{$this->id}";
    }
}
