<?php

namespace PeterSowah\LaravelCashierRevenueCat\Exceptions;

use Exception;

class InvalidEntitlement extends Exception
{
    public static function notFound(string $entitlement): self
    {
        return new self("The RevenueCat entitlement [{$entitlement}] could not be found.");
    }
}
