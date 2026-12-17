<?php

namespace Paymenter\Extensions\Servers\Wizarr;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionStore;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\StorefrontAccess;

/**
 * The shop's pages (categories, products, cart, and Paywarr's catalog and
 * shared-invitation pages) for whoever may buy.
 *
 * Always in the "web" middleware group (Wizarr::boot()). First the private
 * storefront (Access Control): in Application Only and Invite Only, only
 * admitted accounts and staff get the shop pages; in Public nothing changes.
 * Then, when "Only Discord members can see the shop" is on, Discord
 * membership, exactly as before. Home takes unapproved customers to the
 * private landing. Every other page - login, account,
 * invoices, services, tickets, the Discord page itself, admin - is left
 * alone, so existing obligations stay reachable. Pages are only the first
 * line: purchases are checked again inside their transaction (AdmissionGuard).
 */
class ShopGate
{
    /** The booted extension, with the server's settings. Set by Wizarr::boot(). */
    public static ?Wizarr $extension = null;

    /** Whether the Discord shop gate is on. Set by Wizarr::boot(). */
    public static bool $discord = false;

    public const GATED_ROUTES = ['category.show', 'products.show', 'products.checkout', 'cart'];

    /** In a private mode also Paywarr's own ways into a purchase or free access. */
    public const ADMISSION_ROUTES = [...self::GATED_ROUTES, 'extensions.wizarr.catalog', 'extensions.wizarr.public-invite', 'extensions.wizarr.public-invite.submit',
        'extensions.wizarr.pass', 'legacy.extensions.wizarr.pass'];

    public function handle(Request $request, Closure $next)
    {
        // The private landing replaces the home product list for all themes.
        if ($request->routeIs('home') && (new StorefrontAccess(new AdmissionStore))->decide(Auth::user()) !== 'allow') {
            return redirect()->route('extensions.wizarr.shop-access');
        }
        if (!$request->routeIs(...self::ADMISSION_ROUTES)) {
            return $next($request);
        }
        $admission = (new StorefrontAccess(new AdmissionStore))->decide(Auth::user());
        if ($admission !== 'allow') {
            return $this->refuse($admission);
        }
        if (!self::$discord || self::$extension === null || !$request->routeIs(...self::GATED_ROUTES)) {
            return $next($request);
        }

        return match (self::$extension->shopAccessForCurrentUser()) {
            'allow' => $next($request),
            'login' => redirect()->guest(route('login')),
            'connect' => $this->toDiscordPage(Wizarr::t('Connect your Discord account to see the subscriptions.')),
            'join' => $this->toDiscordPage(Wizarr::t('The subscriptions are for members of our Discord only. Join the server, then check again.')),
            default => $this->toDiscordPage(Wizarr::t("We can't check your Discord membership right now. Please try again shortly.")),
        };
    }

    /** Whether a theme should hide the product list (the binding "wizarr.shopLocked"). */
    public static function locked(): bool
    {
        if ((new StorefrontAccess(new AdmissionStore))->decide(Auth::user()) !== 'allow') {
            return true;
        }

        return self::$discord && self::$extension !== null && self::$extension->shopAccessForCurrentUser() !== 'allow';
    }

    private function refuse(string $admission)
    {
        if (!Auth::check()) {
            return redirect()->guest(route('login'));
        }
        if ($admission === 'verify_email') {
            return redirect()->route('verification.notice');
        }

        return redirect()->route('dashboard')->with('notification', ['message' => StorefrontAccess::message($admission), 'type' => 'error']);
    }

    private function toDiscordPage(string $message)
    {
        return redirect()->route('extensions.wizarr.discord')->with('notification', ['message' => $message, 'type' => 'error']);
    }
}
