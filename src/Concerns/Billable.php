<?php

namespace PeterSowah\LaravelCashierRevenueCat\Concerns;

trait Billable
{
    use ManagesCustomer;
    use ManagesEntitlements;
    use ManagesOfferings;
    use ManagesPurchases;
    use ManagesSubscriptions;
    use ManagesVirtualCurrencies;
}
