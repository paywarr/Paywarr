<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionRegistration;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\PremiumAccess;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\ShopPortal;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\StorefrontAccess;

/**
 * The shop's pages (categories, products, cart, and Paywarr's catalog and
 * shared-invitation pages) for whoever may buy.
 *
 * Always in the "web" middleware group (Paywarr::boot()). First the private
 * storefront (Access Control): in Application Only and Invite Only, only
 * admitted accounts and staff get the shop pages; in Public nothing changes.
 * Then, when "Only Discord members can see the shop" is on, Discord
 * membership, exactly as before. Home takes unapproved customers to the
 * private landing. Unauthenticated visitors may reach only the admission,
 * authentication and explicit integration routes. Signed-in customers retain
 * their account, invoices, services, tickets and other existing obligations. Pages are only the first
 * line: purchases are checked again inside their transaction (AdmissionGuard).
 */
class ShopGate
{
    /** The booted extension, with the server's settings. Set by Paywarr::boot(). */
    public static ?Paywarr $extension = null;

    /** Whether the Discord shop gate is on. Set by Paywarr::boot(). */
    public static bool $discord = false;

    public const GATED_ROUTES = ['category.show', 'products.show', 'products.checkout', 'cart'];

    /** In a private mode also Paywarr's own ways into a purchase or free access. */
    public const ADMISSION_ROUTES = [...self::GATED_ROUTES, 'extensions.wizarr.catalog', 'extensions.wizarr.public-invite', 'extensions.wizarr.public-invite.submit',
        'extensions.wizarr.pass', 'legacy.extensions.wizarr.pass'];

    /** Explicit guest exceptions; not a prefix match or a customer-editable URL. */
    private const GUEST_ROUTES = [
        'extensions.wizarr.shop-access', 'extensions.wizarr.shop-access.register',
        'extensions.wizarr.shop-access.buy', 'extensions.wizarr.shop-access.buy.start', 'extensions.wizarr.shop-access.buy.register',
        'login', '2fa', 'password.request', 'password.reset', 'oauth.redirect', 'oauth.handle',
        'extensions.wizarr.discord.login', 'extensions.wizarr.discord.callback',
        'legacy.extensions.wizarr.discord.login', 'legacy.extensions.wizarr.discord.callback',
        // Static PWA resources and signed email preferences, not storefront pages.
        'extensions.wizarr.sw', 'extensions.wizarr.app-manifest', 'extensions.wizarr.app-icon',
        'legacy.extensions.wizarr.app-manifest', 'legacy.extensions.wizarr.app-icon',
        'extensions.wizarr.mail.off', 'extensions.wizarr.mail.off.web', 'legacy.extensions.wizarr.mail.off', 'legacy.extensions.wizarr.mail.off.web',
        'extensions.wizarr.news.off', 'legacy.extensions.wizarr.news.off',
        // Verified / signed machine callbacks keep their existing authentication.
        'extensions.gateways.stripe.webhook', 'extensions.gateways.paypal.webhook',
        'extensions.gateways.paypal_ipn.notify', 'extensions.gateways.mollie.webhook',
        'extensions.paywarr-crypto.notify', 'extensions.wizarr.discord.interactions', 'legacy.extensions.wizarr.discord.interactions',
        'extensions.wizarr.mail.off.now', 'legacy.extensions.wizarr.mail.off.now',
    ];

    private const GUEST_COMPONENTS = ['auth.login', 'auth.tfa', 'auth.password.request', 'auth.password.reset', 'components.locale-switch', 'paywarr-shop-application'];

    public function handle(Request $request, Closure $next)
    {
        if ($request->routeIs('verification.notice') && ShopPortal::waiting() && Auth::user()->hasVerifiedEmail()) {
            return redirect()->route('extensions.wizarr.shop-access.buy');
        }
        if ($request->routeIs('verification.verify')) {
            // Let Paymenter validate the signature and fulfill verification first.
            $wasVerified = Auth::user()?->hasVerifiedEmail();
            $response = $next($request);
            $user = Auth::user();
            if (!$wasVerified && $response->isRedirect() && $user?->hasVerifiedEmail()
                && (ShopPortal::waiting() || PremiumAccess::choice($user) !== null)) {
                return redirect()->route('extensions.wizarr.shop-access.buy')->with('paywarr.resume', true);
            }

            return $response;
        }
        if ($request->routeIs('login', 'register', '2fa') && session()->has(PremiumAccess::SESSION)) {
            view()->share('premiumStep', 2);
        }
        if (self::guestLocked()) {
            if ($request->routeIs('register')) {
                if (!AdmissionRegistration::allows()) {
                    return redirect()->route('extensions.wizarr.shop-access');
                }
                return $next($request)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
            } elseif ($request->routeIs('paymenter.livewire.update', 'livewire.update')) {
                // Livewire verifies the signed snapshot itself. Restrict its guest component
                // names as well so pre-lock storefront snapshots cannot run arbitrary actions.
                if (!self::guestComponentsAllowed($request)) {
                    abort(403);
                }
            } elseif (!$request->routeIs(...self::GUEST_ROUTES)) {
                return redirect()->route('extensions.wizarr.shop-access');
            }
        }
        // The private landing replaces the home product list for all themes.
        if ($request->routeIs('home') && (new StorefrontAccess(new AdmissionStore))->decide(Auth::user()) !== 'allow') {
            return redirect()->route('extensions.wizarr.shop-access');
        }
        if (!$request->routeIs(...self::ADMISSION_ROUTES)) {
            return $next($request);
        }
        $admission = (new StorefrontAccess(new AdmissionStore))->decide(Auth::user());
        if ($admission !== 'allow' && !PremiumAccess::allowsPage($request, Auth::user())) {
            return $this->refuse($admission);
        }
        if ($admission !== 'allow' && $request->routeIs('products.checkout', 'cart')) {
            view()->share('premiumStep', 4);
        }
        if (!self::$discord || self::$extension === null || !$request->routeIs(...self::GATED_ROUTES)) {
            return $next($request);
        }

        return match (self::$extension->shopAccessForCurrentUser()) {
            'allow' => $next($request),
            'login' => redirect()->guest(route('login')),
            'connect' => $this->toDiscordPage(Paywarr::t('Connect your Discord account to see the subscriptions.')),
            'join' => $this->toDiscordPage(Paywarr::t('The subscriptions are for members of our Discord only. Join the server, then check again.')),
            default => $this->toDiscordPage(Paywarr::t("We can't check your Discord membership right now. Please try again shortly.")),
        };
    }

    private static function guestComponentsAllowed(Request $request): bool
    {
        $components = $request->input('components');
        if (!is_array($components) || $components === []) {
            return false;
        }
        foreach ($components as $component) {
            $snapshot = is_array($component) ? ($component['snapshot'] ?? null) : null;
            $data = is_string($snapshot) ? json_decode($snapshot, true) : null;
            $name = $data['memo']['name'] ?? null;
            if ($name === 'auth.register' && AdmissionRegistration::allows()) {
                continue;
            }
            if (!in_array($name, self::GUEST_COMPONENTS, true)) {
                return false;
            }
        }

        return true;
    }

    /** The theme uses this same decision to remove ordinary guest navigation. */
    public static function guestLocked(): bool
    {
        return !Auth::check() && (new AdmissionStore)->mode() !== 'public';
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
