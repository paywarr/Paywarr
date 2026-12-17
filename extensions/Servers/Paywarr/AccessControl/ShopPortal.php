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
            $apply = $settings['mode'] === 'application' && $settings['open'] && $status === 'none'
                && ($user === null || $verified) && !session()->has('impersonating');
        } catch (Throwable) {
            return response('Shop access is temporarily unavailable.', 503)->header('Cache-Control', 'private, no-store');
        }

        if ($user === null && !session()->has('url.intended')) {
            // Return from native login or registration without replacing an invoice or support destination.
            session()->put('url.intended', route('extensions.wizarr.shop-access', [], false));
        }
        $copy = AdmissionCopy::texts();
        $html = view('wizarr::client.shop-access', compact('mode', 'user', 'verified', 'status', 'apply', 'copy'))->render();

        return response()->view('layouts.app', ['slot' => new HtmlString($html), 'title' => $copy[$mode === 'invite' ? 'title_invite' : 'title_application']])
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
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
