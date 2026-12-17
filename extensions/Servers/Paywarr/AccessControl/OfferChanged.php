<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Wizarr\AccessControl;

use DomainException;

/** The offer the customer confirmed is no longer the current one (amount, currency, tax, terms, validity, gateways or settings). */
final class OfferChanged extends DomainException
{
    public function __construct()
    {
        parent::__construct('The offer changed. Review it again.');
    }
}
