<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use DomainException;

/** The pool has no free seat: nothing was allocated. */
final class PoolFull extends DomainException
{
    public function __construct()
    {
        parent::__construct('No seat is available.');
    }
}
