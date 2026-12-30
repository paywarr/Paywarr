<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Servers\Paywarr\CustomerPage;
use Throwable;

final class ShopPortal
{
    // A verification link may be opened in a different session. Keep the
    // originating browser's intent separate from the single-request login flash.
    private const WAITING = 'paywarr.waiting_for_verification';

    public static function waiting(): bool
    {
        return Auth::check() && session(self::WAITING . '.user') === Auth::id();
    }

    /** Also follow verification while the customer is on Paymenter's resend page. */
    public static function verificationFooter(): array
    {
        if (!request()->routeIs('extensions.wizarr.shop-access.buy', 'verification.notice')
            || request()->has('change') || !self::waiting() || Auth::user()->hasVerifiedEmail()) {
            return [];
        }

        return ['view' => new HtmlString(view('wizarr::client.shop-wait')->render())];
    }

    public function show()
    {
        $store = new AdmissionStore;
        $mode = $store->mode();
        if ($mode === 'public') {
            return redirect()->route('home');
        }
        $user = Auth::user();
        $verified = $user !== null && $user->hasVerifiedEmail();
        try {
            $settings = AdmissionSettings::read();
            $status = $verified ? $store->forUser((int) $user->id, $user->email) : 'none';
            $seats = new AdmissionSeats;
            if ($status === 'approved' && $seats->status(AdmissionStore::key((string) $user->email)) !== null) {
                $status = 'lapsed';
            }
            if ($status === 'invited' && $user !== null) {
                if ((new AdmissionOnboarding($store))->redeemRegistered()) {
                    return redirect()->route('home');
                }
                $record = $store->find($user->email);
                if (($record['expires_at'] ?? PHP_INT_MAX) <= time()) {
                    $status = 'expired';
                }
            }
            $allowed = (new StorefrontAccess($store))->decide($user) === 'allow';
            if ($allowed) {
                return redirect()->route('home');
            }
            // Applications need a free ordinary seat; when full the form disappears (pending ones stay in review).
            $full = $settings['mode'] === 'application' && $settings['open'] && !$seats->hasRoom('ordinary');
            $apply = $settings['mode'] === 'application' && $settings['open'] && !$full && $status === 'none'
                && ($user === null || $verified) && !session()->has('impersonating');
            // Paid access: only while sales are on and a premium seat is free; an open attempt can always be resumed.
            $attempt = AdmissionPayments::openAttempt($user);
            $buy = $attempt === null && !session()->has('impersonating')
                && ((AdmissionPayments::open() && (!$verified || AdmissionPayments::eligible($user)))
                    || (OneTimeAccess::open() && (!$verified || OneTimeAccess::eligible($user))));
        } catch (Throwable) {
            return response('Shop access is temporarily unavailable.', 503)->header('Cache-Control', 'private, no-store');
        }

        if ($user === null && !session()->has('url.intended')) {
            // Return from native login or registration without replacing an invoice or support destination.
            session()->put('url.intended', route('extensions.wizarr.shop-access', [], false));
        }
        $copy = AdmissionCopy::texts();
        // The query chooses presentation only. The existing server-side policy decides
        // whether an application or invitation registration form may be shown.
        $requested = request()->query('view');
        $invitation = $user === null && !config('settings.registration_disabled');
        $screen = match (true) {
            $requested === 'apply' && $apply && !session('shop_access_notice') => 'apply',
            $requested === 'invitation' && $invitation => 'invitation',
            default => 'home',
        };
        $title = match ($screen) {
            'apply' => $copy['application_heading'],
            'invitation' => $copy['register_heading'],
            default => $copy[$mode === 'invite' ? 'title_invite' : 'title_application'],
        };

        return response(CustomerPage::show('shop-access', $title, compact('mode', 'user', 'verified', 'status', 'apply', 'copy', 'full', 'buy', 'attempt', 'screen'), 'wizarr::client.shop-access'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /** GET /shop-access/buy: one-time access and the products on offer, and the customer's choice. */
    public function buy()
    {
        if (!in_array((new AdmissionStore)->mode(), ['application', 'invite'], true)) {
            return redirect()->route('home');
        }
        $user = Auth::user();
        if (request()->has('verification_status')) {
            // Status only. Never follow checkout redirects in a background request.
            return response()->json(['verified' => self::waiting() && $user?->hasVerifiedEmail()])
                ->header('Cache-Control', 'private, no-store');
        }
        try {
            if (($attempt = AdmissionPayments::openAttempt($user)) !== null && $attempt->invoice_id !== null) {
                return redirect()->route('invoices.show', \App\Models\Invoice::findOrFail($attempt->invoice_id));
            }
            $settings = AdmissionPayments::read();
            $catalog = PremiumAccess::catalog($settings);
            $open = AdmissionPayments::open();
            $verified = $user !== null && $user->hasVerifiedEmail();
            $eligible = $verified && AdmissionPayments::eligible($user, null, $settings);
            $once = OneTimeAccess::open() && (!$verified || OneTimeAccess::eligible($user)) ? OneTimeAccess::offer($verified ? $user : null) : null;
            $choice = PremiumAccess::choice($user);
            $chosen = $choice === null ? null : PremiumAccess::offered($choice['product_id'], $settings);
            $resume = session('paywarr.resume', false);
            // The email tab can share this session. Its flash must not consume
            // the original tab's intent before that tab returns to the cart.
            if ($verified && !$resume && self::waiting()) {
                $waiting = session()->pull(self::WAITING);
                $resume = $waiting['choice'] === $choice;
            } elseif ($user && !$verified && ($chosen || $once) && !request()->has('change') && !session()->has('impersonating')) {
                session()->put(self::WAITING, ['user' => $user->id, 'choice' => $choice]);
            }
            if ($chosen?->category && $eligible && $resume && !request()->has('change') && !session()->has('shop_access_error')
                && AdmissionPayments::eligible($user, (int) $chosen->server_id, $settings)) {
                // Paymenter auto-adds a single-plan product on checkout mount.
                // A second tab sharing this cart must not add another copy.
                if (\App\Classes\Cart::items()->contains('product_id', $chosen->id)) {
                    return redirect()->route('cart');
                }

                return redirect()->route('products.checkout', ['category' => $chosen->category, 'product' => $chosen]);
            }
        } catch (Throwable) {
            return response('Shop access is temporarily unavailable.', 503)->header('Cache-Control', 'private, no-store');
        }
        if ($user === null && ($chosen !== null || $once !== null)) {
            session()->put('url.intended', route('extensions.wizarr.shop-access.buy', [], false));
        }
        $copy = AdmissionCopy::texts();
        $currency = session('currency', config('settings.default_currency'));

        return response(CustomerPage::show('shop-buy', $copy['buy_heading'], ['copy' => $copy, 'user' => $user, 'verified' => $verified, 'eligible' => $eligible,
            'open' => $open, 'once' => $once, 'catalog' => $catalog, 'chosen' => $chosen, 'terms' => $settings['terms'], 'currency' => $currency,
            'impersonating' => session()->has('impersonating')], 'wizarr::client.shop-buy'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * POST /shop-access/buy: the customer chooses a product and accepts the
     * terms. A verified customer who may buy goes on to Paymenter's native product
     * checkout; otherwise back here to sign in, register or verify first, with the
     * choice kept.
     */
    public function startBuy(Request $request)
    {
        $user = Auth::user();
        $copy = AdmissionCopy::texts();
        $product = $request->query('product');
        if (!$request->hasValidRelativeSignature() || $request->query('terms') !== hash('sha256', AdmissionPayments::read()['terms'])
            || $request->input('accept') !== '1' || !is_string($product) || !ctype_digit($product)
            || (int) $request->query('server') !== (int) PremiumAccess::offered((int) $product)?->server_id
            || ($choice = PremiumAccess::choose($user, (int) $product)) === null) {
            return redirect()->route('extensions.wizarr.shop-access.buy')->with('shop_access_error', $copy['buy_changed']);
        }
        $chosen = PremiumAccess::offered($choice['product_id']);
        if ($user === null || !$user->hasVerifiedEmail() || !AdmissionPayments::eligible($user, $choice['server_id']) || $chosen?->category === null) {
            return redirect()->route('extensions.wizarr.shop-access.buy');
        }

        return redirect()->route('products.checkout', ['category' => $chosen->category, 'product' => $chosen]);
    }

    /** POST /shop-access/buy/one-time: the confirmed offer holds a place and opens Paymenter's own invoice. */
    public function startOneTime(Request $request)
    {
        $copy = AdmissionCopy::texts();
        $token = $request->query('offer');
        try {
            if (!$request->hasValidRelativeSignature() || $request->input('accept') !== '1' || !is_string($token)) {
                throw new DomainException('The offer changed.');
            }

            return redirect()->route('invoices.show', OneTimeAccess::start(Auth::user(), $token, $copy['buy_item']));
        } catch (Throwable $e) {
            if (!$e instanceof DomainException) {
                report($e);
            }

            return redirect()->route('extensions.wizarr.shop-access.buy')->with('shop_access_error', $copy['buy_once_changed']);
        }
    }

    /** POST /shop-access/buy/register: a new customer opens native registration to buy access. */
    public function buyRegister(Request $request)
    {
        if (AdmissionRegistration::startPurchase($request->input('access') === OneTimeAccess::POOL)) {
            session()->put('url.intended', route('extensions.wizarr.shop-access.buy', [], false));

            return redirect()->route('register');
        }

        return redirect()->route('extensions.wizarr.shop-access.buy')->with('shop_access_error', AdmissionCopy::texts()['registration_error']);
    }

    public function register(Request $request)
    {
        $email = $request->input('email');
        $token = $request->input('invitation');
        if (is_string($email) && is_string($token) && AdmissionRegistration::start($email, trim($token))) {
            if (session('url.intended') === route('extensions.wizarr.shop-access.buy', [], false)) {
                session()->forget('url.intended');
            }

            return redirect()->route('register');
        }

        return redirect()->route('extensions.wizarr.shop-access', ['view' => 'invitation'])->with('shop_access_error', AdmissionCopy::texts()['registration_error']);
    }

    public function redeem(Request $request)
    {
        $token = $request->input('invitation');
        if (is_string($token) && (new AdmissionOnboarding(new AdmissionStore))->redeem(trim($token))) {
            return redirect()->route('home')->with('notification', ['type' => 'success', 'message' => AdmissionCopy::texts()['redeem_success']]);
        }

        return redirect()->route('extensions.wizarr.shop-access')->with('shop_access_error',
            AdmissionCopy::texts()['redeem_error']);
    }
}
