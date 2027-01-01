<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use App\Exceptions\DisplayException;
use App\Models\Category;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Paymenter\Extensions\Servers\Paywarr\ShopGate;

/**
 * Admission at the purchase transaction boundary, for every product (not
 * only Paywarr's): Paymenter's checkout (Livewire Cart::checkout, any theme),
 * an upgrade, and every Paywarr flow that creates a service for the customer
 * (shared invitations and the like). A refusal throws a DisplayException
 * before the row is written; Paymenter rolls the transaction back and shows
 * the message. Existing invoices, payments, renewals, cancellations and
 * tickets create none of these rows, so they keep working for anyone.
 *
 * The admission is read with the account binding locked (FOR UPDATE on
 * MariaDB; SQLite serializes the writing transactions), so a revocation
 * committing during the checkout either comes first and is seen, or waits.
 */
final class AdmissionGuard
{
    public const ORDER = ['admin.orders.create'];
    public const SERVICE = ['admin.services.create', 'admin.services.update'];
    public const CHANGE = ['admin.services.update'];

    private static bool $registered = false;

    /** Called by Paywarr::boot(); once per process. */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        User::creating(fn () => ShopGate::$extension?->refuseOtherSignUps());
        User::creating(fn (User $user) => AdmissionRegistration::check($user));
        User::created(fn (User $user) => AdmissionRegistration::bind($user));
        Event::listen(Verified::class, function (Verified $event): void {
            if ($event->user instanceof User && (int) $event->user->id === (int) Auth::id()) {
                (new AdmissionOnboarding(new AdmissionStore))->redeemRegistered();
            }
        });
        // Premium Access: a customer who is not admitted may buy a chosen premium product (PremiumAccess reserves its place).
        // Never return false from these listeners: Eloquent would silently skip the save.
        Order::creating(function (Order $order): void {
            PremiumAccess::allowsOrder($order->user_id) || self::check($order->user_id, self::ORDER);
        });
        Service::creating(function (Service $service): void {
            PremiumAccess::claim($service) || self::check($service->user_id, self::SERVICE);
        });
        PremiumAccess::register();
        if (class_exists(ServiceUpgrade::class)) {
            ServiceUpgrade::creating(fn (ServiceUpgrade $upgrade) => self::check(Service::whereKey($upgrade->service_id)->value('user_id'), self::CHANGE));
        }
        // The shop's listing (Paymenter's home page and shop menu, in every theme) is the root categories;
        // a service's own category (its product) is not listed this way and stays readable.
        Category::addGlobalScope('paywarr-admission', function (Builder $query): void {
            if (self::listing($query) && self::hidesShop()) {
                $query->whereRaw('1 = 0');
            }
        });
    }

    /** Throws unless the purchase may go ahead. */
    public static function check(mixed $ownerId, array $permissions): void
    {
        $refusal = self::refusal($ownerId, $permissions, true);
        if ($refusal !== null) {
            throw new DisplayException(StorefrontAccess::message($refusal));
        }
    }

    /**
     * Null when a new purchase for $ownerId may go ahead, else the refusal.
     * Public changes nothing. An authenticated customer is always checked
     * (also through Livewire or while an admin impersonates them). Staff pass
     * only with one of $permissions, the admin API only with a key holding
     * one; otherwise a role is a customer. Without an authenticated user, a
     * web request is checked against the owner; console and queue work
     * (renewals, admin commands) is not.
     *
     * @param list<string> $permissions
     */
    public static function refusal(mixed $ownerId, array $permissions, bool $lock = false): ?string
    {
        $store = new AdmissionStore;
        $mode = $store->mode();
        if ($mode === 'public') {
            return null;
        }
        $actor = Auth::user();
        $actor = $actor instanceof User ? $actor : null;
        if ($actor !== null && StorefrontAccess::staff($actor, $permissions)) {
            return null;
        }
        if ($actor === null && (self::apiKeyAllows($permissions) || app()->runningInConsole())) {
            return null;
        }
        $ownerId = is_numeric($ownerId) ? (int) $ownerId : 0;
        $owner = $actor !== null && (int) $actor->id === $ownerId ? null : User::find($ownerId);
        if ($actor === null && $owner === null) {
            // A web request creating a purchase for nobody we know: refuse rather than guess.
            return 'unavailable';
        }
        $access = new StorefrontAccess($store);

        return $access->purchaseRefusal($actor, $owner, $lock, $permissions);
    }

    /** Paymenter's admin API (AdminApi middleware) with a key holding one of $permissions. */
    public static function apiKeyAllows(array $permissions): bool
    {
        if (!app()->bound('request')) {
            return false;
        }
        $granted = request()->attributes->get('api_key_permissions');

        return is_array($granted) && array_intersect($permissions, $granted) !== [];
    }

    /** A query for the shop's root categories (whereNull parent_id), as Paymenter lists them. */
    private static function listing(Builder $query): bool
    {
        foreach ($query->getQuery()->wheres as $where) {
            if (($where['type'] ?? '') === 'Null' && in_array($where['column'] ?? '', ['parent_id', 'categories.parent_id'], true)) {
                return true;
            }
        }

        return false;
    }

    /** Whether this web request's user may not see the shop; asked once per request. */
    private static function hidesShop(): bool
    {
        if (app()->runningInConsole() || !app()->bound('request')) {
            return false;
        }
        $attributes = request()->attributes;
        if (!$attributes->has('paywarr.shop_hidden')) {
            $attributes->set('paywarr.shop_hidden', (new StorefrontAccess(new AdmissionStore))->decide(Auth::user()) !== 'allow');
        }

        return (bool) $attributes->get('paywarr.shop_hidden');
    }
}
