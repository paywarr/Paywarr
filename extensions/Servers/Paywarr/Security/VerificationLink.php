<?php

namespace Paymenter\Extensions\Servers\Wizarr\Security;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Servers\Wizarr\Wizarr;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Paymenter's email verification link ("Verify Email") behind a reverse proxy.
 *
 * Paymenter signs links with APP_URL (forceRootUrl) and replaces the request's
 * hasValidSignature() with a check against that address. Laravel's "signed"
 * middleware, which guards verification.verify, calls
 * hasValidSignatureWhileIgnoring() instead: it compares with the address the
 * request arrived on. Behind a proxy that ends TLS (Cloudflare Tunnel, nginx)
 * and without Trusted Proxies that is http://, so every mailed link failed with
 * 403 while a check in code passed. This makes the middleware accept either
 * form. The HMAC, the expiry, the path and the query are still checked; only
 * the scheme and host come from APP_URL, which the link was signed with.
 *
 * A link that still fails, has expired or belongs to another signed-in account
 * gets a page that says what to do, still with status 403.
 */
class VerificationLink
{
    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        if (UrlGenerator::hasMacro('alternateHasValidSignature')) {
            Request::macro('hasValidSignatureWhileIgnoring', function ($ignoreQuery = [], $absolute = true) {
                /** @var Request $this */
                return URL::hasValidSignature($this, $absolute, $ignoreQuery)
                    || ($absolute && is_array($ignoreQuery) && URL::alternateHasValidSignature($this, true, $ignoreQuery));
            });
        }
        try {
            $handler = app(ExceptionHandler::class);
            if (method_exists($handler, 'renderable')) {
                $handler->renderable(fn (HttpExceptionInterface $e, $request) => $request instanceof Request ? self::page($e, $request) : null);
            }
        } catch (Throwable) {
            // Without it Paymenter's own 403 page is shown, as before.
        }
    }

    /** Which page a refused verification link gets: expired, invalid or account; null for anything else. */
    public static function reason(HttpExceptionInterface $e, Request $request): ?string
    {
        if ($e->getStatusCode() !== 403 || !$request->routeIs('verification.verify')) {
            return null;
        }
        if (!$e instanceof InvalidSignatureException) {
            // EmailVerificationRequest: the link is for another account than the one signed in.
            return 'account';
        }
        $correct = URL::hasCorrectSignature($request) || (UrlGenerator::hasMacro('alternateHasCorrectSignature') && URL::alternateHasCorrectSignature($request));

        return $correct && !URL::signatureHasNotExpired($request) ? 'expired' : 'invalid';
    }

    private static function page(HttpExceptionInterface $e, Request $request)
    {
        $reason = self::reason($e, $request);
        if ($reason === null) {
            return null;
        }
        [$title, $text] = match ($reason) {
            'expired' => [Wizarr::t('This link has expired'), Wizarr::t('Verification links work for a limited time. Send yourself a new one and use the newest mail.')],
            'account' => [Wizarr::t('This link is for another account'), Wizarr::t('You are signed in with a different account than the one this mail was sent to. Log out, sign in with the account you registered, and open the link again.')],
            default => [Wizarr::t('This link doesn\'t work'), Wizarr::t('It may be incomplete or changed on the way. Send yourself a new verification mail.')],
        };
        [$href, $label] = !Auth::check() ? [route('login'), Wizarr::t('Log in')]
            : ($reason === 'account' ? [route('dashboard'), Wizarr::t('Dashboard')] : [route('verification.notice'), Wizarr::t('Send a new link')]);
        $html = '<div class="container mt-14" style="max-width:40rem" data-verify-link="' . e($reason) . '"><h1 style="font-size:1.6rem;font-weight:800;margin-bottom:.6rem">' . e($title) . '</h1>'
            . '<p style="opacity:.85;margin-bottom:1rem">' . e($text) . '</p>'
            . '<a href="' . e($href) . '" class="bg-primary text-white font-semibold rounded-lg px-4 py-2">' . e($label) . '</a></div>';

        return response(view('layouts.app', ['slot' => new HtmlString($html), 'title' => $title]), 403)->header('Cache-Control', 'private, no-store');
    }
}
