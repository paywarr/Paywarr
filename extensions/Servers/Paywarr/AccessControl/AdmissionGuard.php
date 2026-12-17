<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Wizarr\AccessControl;

use App\Exceptions\DisplayException;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Admission at the purchase transaction boundary, for every product (not
 * only Paywarr's): Paymenter's checkout (Livewire Cart::checkout, any theme),
 * an upgrade, and every Paywarr flow that creates a service for the customer
 * (shared invitations and the like). A refusal throws a DisplayException
 * before the row is written; Paymenter rolls the transaction back and shows
 * the message. Existing invoices, payments, renewals, cancellations and
 * tickets create none of these rows, so they keep working for anyone.
 */
final class AdmissionGuard
{
    private static bool $registered = false;

    /** Called by Wizarr::boot(); once per process. */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        Order::creating(fn (Order $order) => self::check($order->user_id));
        Service::creating(fn (Service $service) => self::check($service->user_id));
        if (class_exists(ServiceUpgrade::class)) {
            ServiceUpgrade::creating(fn (ServiceUpgrade $upgrade) => self::check(Service::whereKey($upgrade->service_id)->value('user_id')));
        }
    }

    /**
     * Throws unless the purchase may go ahead. An authenticated customer is
     * always checked (also through Livewire or while an admin impersonates
     * them). Without an authenticated user, a web request is checked against
     * the owner; console and queue work (renewals, admin commands) is not.
     */
    public static function check(mixed $ownerId): void
    {
        $actor = Auth::user();
        if ($actor instanceof User && StorefrontAccess::staff($actor)) {
            return;
        }
        if (!$actor instanceof User && app()->runningInConsole()) {
            return;
        }
        $ownerId = is_numeric($ownerId) ? (int) $ownerId : 0;
        $owner = $actor instanceof User && (int) $actor->id === $ownerId ? null : User::find($ownerId);
        if (!$actor instanceof User && $owner === null) {
            // A web request creating a purchase for nobody we know: refuse rather than guess.
            if ((new AdmissionStore)->mode() !== 'public') {
                throw new DisplayException(StorefrontAccess::message('unavailable'));
            }

            return;
        }
        $refusal = (new StorefrontAccess(new AdmissionStore))->purchaseRefusal($actor instanceof User ? $actor : null, $owner);
        if ($refusal !== null) {
            throw new DisplayException(StorefrontAccess::message($refusal));
        }
    }
}
