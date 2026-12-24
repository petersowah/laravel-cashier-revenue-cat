<?php

namespace PeterSowah\LaravelCashierRevenueCat\Exceptions;

use Exception;
use Illuminate\Database\Eloquent\Model;

class InvalidCustomer extends Exception
{
    public static function notYetCreated(Model $owner): self
    {
        return new self(class_basename($owner).' is not a RevenueCat customer yet. See the createAsRevenueCatCustomer method.');
    }
}
