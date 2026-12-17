<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Wizarr\AccessControl;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Throwable;

final class ShopPortal
{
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
            $buy = $attempt === null && AdmissionPayments::open() && !session()->has('impersonating')
                && ($user === null || !$verified || AdmissionPayments::eligible($user));
        } catch (Throwable) {
            return response('Shop access is temporarily unavailable.', 503)->header('Cache-Control', 'private, no-store');
        }

        if ($user === null && !session()->has('url.intended')) {
            // Return from native login or registration without replacing an invoice or support destination.
            session()->put('url.intended', route('extensions.wizarr.shop-access', [], false));
        }
        $copy = AdmissionCopy::texts();
        $html = view('wizarr::client.shop-access', compact('mode', 'user', 'verified', 'status', 'apply', 'copy', 'full', 'buy', 'attempt'))->render();

        return response()->view('layouts.app', ['slot' => new HtmlString($html), 'title' => $copy[$mode === 'invite' ? 'title_invite' : 'title_application']])
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /** GET /shop-access/buy: the offer with the final amount, before anything is reserved. */
    public function buy()
    {
        if (!in_array((new AdmissionStore)->mode(), ['application', 'invite'], true)) {
            return redirect()->route('home');
        }
        $user = Auth::user();
        try {
            if (($attempt = AdmissionPayments::openAttempt($user)) !== null) {
                return redirect()->route('invoices.show', \App\Models\Invoice::findOrFail($attempt->invoice_id));
            }
            $settings = AdmissionPayments::read();
            $open = AdmissionPayments::open();
            $verified = $user !== null && $user->hasVerifiedEmail();
            $eligible = $verified && AdmissionPayments::eligible($user);
            $quote = $open ? AdmissionPayments::quote($verified ? $user : null, $settings) : null;
            $days = (new AdmissionSeats)->pools()['premium']['validity_days'];
            $nonce = null;
            if ($open && $eligible) {
                // What this page shows is what can be invoiced: the offer is kept server-side, the form carries only its nonce.
                $offer = AdmissionPayments::offer($user);
                $quote = $offer;
                $days = $offer['validity_days'];
                $settings['terms'] = $offer['terms'];
                $nonce = bin2hex(random_bytes(16));
                $offers = array_filter((array) session()->get(AdmissionPayments::OFFERS, []), fn ($o) => is_array($o) && ($o['until'] ?? 0) > time());
                session()->put(AdmissionPayments::OFFERS, array_slice($offers, -4, null, true) + [$nonce => $offer]);
            }
        } catch (Throwable) {
            return response('Shop access is temporarily unavailable.', 503)->header('Cache-Control', 'private, no-store');
        }
        if ($user === null) {
            session()->put('url.intended', route('extensions.wizarr.shop-access.buy', [], false));
        }
        $copy = AdmissionCopy::texts();
        $html = view('wizarr::client.shop-buy', ['copy' => $copy, 'user' => $user, 'verified' => $verified, 'eligible' => $eligible,
            'open' => $open, 'quote' => $quote, 'days' => $days, 'terms' => $settings['terms'], 'nonce' => $nonce,
            'impersonating' => session()->has('impersonating')])->render();

        return response()->view('layouts.app', ['slot' => new HtmlString($html), 'title' => $copy['buy_heading']])
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    /** POST /shop-access/buy: the confirmed amount reserves a seat and opens the native invoice. */
    public function startBuy(Request $request)
    {
        $user = Auth::user();
        $copy = AdmissionCopy::texts();
        $nonce = $request->input('offer');
        $offers = (array) session()->get(AdmissionPayments::OFFERS, []);
        $offer = is_string($nonce) ? ($offers[$nonce] ?? null) : null;
        if (!$user || $request->input('accept') !== '1' || !is_array($offer)) {
            return redirect()->route('extensions.wizarr.shop-access.buy')->with('shop_access_error', $copy['buy_changed']);
        }
        try {
            $invoice = (new AdmissionPayments)->start($user, $offer, $copy['buy_item']);
            unset($offers[$nonce]);
            session()->put(AdmissionPayments::OFFERS, $offers);
        } catch (Throwable $e) {
            $message = $e instanceof OfferChanged ? $copy['buy_changed'] : $copy['buy_error'];

            return redirect()->route('extensions.wizarr.shop-access.buy')->with('shop_access_error', $message);
        }

        return redirect()->route('invoices.show', $invoice);
    }

    /** POST /shop-access/buy/register: a new customer opens native registration to buy access. */
    public function buyRegister(Request $request)
    {
        $email = $request->input('email');
        if (is_string($email) && AdmissionRegistration::startPurchase($email)) {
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
            return redirect()->route('register');
        }

        return redirect()->route('extensions.wizarr.shop-access')->with('shop_access_error', AdmissionCopy::texts()['registration_error']);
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
