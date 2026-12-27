<?php

namespace Paywarr\Studio;

use InvalidArgumentException;

/** Where a button or a menu item may lead: one of the shop's own places, an ordinary page of the shop, or a safe address elsewhere. */
final class Links
{
    /** key => name, the route's names (the first that exists is used), Remix icon, what it needs */
    public const PLACES = [
        'home' => ['name' => 'Home', 'routes' => ['dashboard'], 'icon' => 'home', 'signed' => true, 'required' => 'Customers must be able to find their way back'],
        'watch' => ['name' => 'Watch', 'routes' => ['extensions.wizarr.watch', 'extensions.wizarr.requests'], 'icon' => 'film', 'signed' => true, 'needs' => 'media'],
        'stats' => ['name' => 'My stats', 'routes' => ['extensions.paywarr-stats'], 'icon' => 'chart', 'signed' => true, 'needs' => 'stats'],
        'subscriptions' => ['name' => 'Subscriptions', 'routes' => ['services'], 'icon' => 'stack', 'signed' => true],
        'billing' => ['name' => 'Billing', 'routes' => ['invoices'], 'icon' => 'bill', 'signed' => true, 'required' => 'Customers must be able to find what they owe'],
        'support' => ['name' => 'Support', 'routes' => ['tickets'], 'icon' => 'chat', 'signed' => true],
        'account' => ['name' => 'Account', 'routes' => ['account'], 'icon' => 'user', 'signed' => true, 'required' => 'Password, sign-in and sign-out are here'],
        'shop' => ['name' => 'Shop', 'routes' => ['home'], 'icon' => 'store'],
        'cart' => ['name' => 'Cart', 'routes' => ['cart'], 'icon' => 'cart'],
        'login' => ['name' => 'Sign in', 'routes' => ['login'], 'icon' => 'user'],
        'register' => ['name' => 'Create an account', 'routes' => ['register'], 'icon' => 'user'],
        'news' => ['name' => 'What\'s new', 'routes' => ['extensions.wizarr.whats-new'], 'icon' => 'news'],
        'devices' => ['name' => 'My devices', 'routes' => ['extensions.wizarr.devices'], 'icon' => 'device', 'signed' => true, 'needs' => 'media'],
    ];

    public const ICONS = [
        'home' => 'ri-home-5-line', 'film' => 'ri-film-line', 'chart' => 'ri-bar-chart-2-line', 'stack' => 'ri-stack-line', 'bill' => 'ri-bill-line', 'chat' => 'ri-chat-3-line',
        'user' => 'ri-user-line', 'store' => 'ri-store-2-line', 'cart' => 'ri-shopping-cart-2-line', 'news' => 'ri-megaphone-line', 'device' => 'ri-device-line', 'help' => 'ri-question-line',
        'star' => 'ri-star-line', 'gift' => 'ri-gift-line', 'heart' => 'ri-heart-line', 'calendar' => 'ri-calendar-2-line', 'link' => 'ri-link', 'info' => 'ri-information-line', 'music' => 'ri-music-2-line', 'book' => 'ri-book-2-line',
    ];

    /** @return array<string, array<string, mixed>> */
    public static function places(): array
    {
        $more = [];
        foreach (Extensions::of('places') as $key => $place) {
            if (is_string($place['name'] ?? null) && is_string($place['route'] ?? null)) {
                $more[$key] = ['name' => $place['name'], 'routes' => [$place['route']], 'icon' => isset(self::ICONS[$place['icon'] ?? '']) ? $place['icon'] : 'link', 'signed' => (bool) ($place['signed'] ?? false)];
            }
        }

        return self::PLACES + $more;
    }

    /** Why an address cannot be used; null when it can. */
    public static function refusal(mixed $link): ?string
    {
        if (!is_string($link) || $link === '' || strlen($link) > 500 || preg_match('/[\x00-\x20\x7f\\\\<>"\'`{}]/', $link)) {
            return 'Write a page of the shop, such as /products, or an address that starts with https://';
        }
        if (isset(self::places()[$link]) || preg_match('/^[a-z][a-z0-9]*[.-][a-z0-9_-]+$/D', $link)) {
            return null;
        }
        if ($link[0] === '/') {
            if (!preg_match('~^/(?:[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*)?/?$~D', $link)) {
                return 'Write only the page\'s path, such as /products';
            }

            return preg_match('~^/(?:admin|logout|livewire|api|oauth|extensions|webhook)(?:/|$)~i', $link) ? 'This page is not for customers' : null;
        }
        if (preg_match('/^mailto:[a-z0-9._+-]+@[a-z0-9-]+(?:\.[a-z0-9-]+)+$/iD', $link)) {
            return null;
        }
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $link) && !str_starts_with(strtolower($link), 'https:')) {
            return 'Only addresses that start with https:// are safe. Others may run code or show the page unprotected';
        }

        return preg_match('~^https://[a-z0-9-]+(?:\.[a-z0-9-]+)+(?::\d{2,5})?(?:[/?#][^\s]*)?$~iD', $link) ? null : 'Write the whole address, such as https://example.com/page';
    }

    public static function check(mixed $link): void
    {
        if (($why = self::refusal($link)) !== null) {
            throw new InvalidArgumentException($why);
        }
    }

    public static function outside(string $link): bool
    {
        return str_starts_with(strtolower($link), 'https:') || str_starts_with($link, 'mailto:');
    }

    /** Null: the place has no page in this shop. */
    public static function url(string $link): ?string
    {
        if (self::outside($link) || $link[0] === '/') {
            return $link;
        }
        foreach (self::places()[$link]['routes'] ?? [] as $route) {
            if (\Illuminate\Support\Facades\Route::has($route)) {
                return route($route);
            }
        }

        return null;
    }
}
