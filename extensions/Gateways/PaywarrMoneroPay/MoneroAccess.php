<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

final class MoneroAccess
{
    public static function canView($user): bool
    {
        return $user!==null && $user->hasPermission('admin.invoices.viewAny') &&
            $user->hasPermission('admin.invoice_transactions.viewAny');
    }

    public static function canConfigure($user): bool
    {
        return self::canView($user)&&$user->hasPermission('admin.gateways.update');
    }
}
