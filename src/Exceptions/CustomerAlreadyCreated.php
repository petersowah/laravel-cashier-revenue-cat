<?php

namespace PeterSowah\LaravelCashierRevenueCat\Exceptions;

use Exception;
use Illuminate\Database\Eloquent\Model;

class CustomerAlreadyCreated extends Exception
{
    public static function exists(Model $owner, string $revenueCatId): self
    {
        return new self(class_basename($owner)." is already a RevenueCat customer with ID {$revenueCatId}.");
    }
}
