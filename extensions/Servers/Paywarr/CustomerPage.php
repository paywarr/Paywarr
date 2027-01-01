<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Draws Paywarr's customer pages. Each has a shared view, and a design may
 * have its own as views/customer/<page>.blade.php, with the same data
 * (docs/theme-contract.md). What a customer may see and do is decided before
 * this, in the page's own method; a view only draws it.
 */
final class CustomerPage
{
    /** The page in the shop's layout. */
    public static function show(string $page, string $title, array $data = [], ?string $shared = null)
    {
        return view('layouts.app', ['slot' => self::html($page, ['title' => $title] + $data, $shared), 'title' => $title]);
    }

    /** A page with nothing on it: why, and one button to go on with ([label, url]; null: next()). */
    public static function blank(string $text, ?array $button = null): HtmlString
    {
        $button ??= self::next();

        return new HtmlString('<p style="opacity:.8">' . e($text) . '</p>' . ($button ? self::button(...$button) : ''));
    }

    public static function button(string $label, string $url): string
    {
        return '<p style="margin-top:1rem"><a class="bg-primary text-white font-semibold rounded-lg px-4 py-2" style="display:inline-flex;align-items:center;text-decoration:none" href="' . e($url) . '">' . e($label) . '</a></p>';
    }

    /** What the customer can do next: watch, see to a subscription ($setup: their user is not there yet), or choose one. */
    public static function next(bool $setup = false): array
    {
        try {
            $services = Service::where('user_id', Auth::id())->whereIn('status', ['active', 'suspended', 'pending'])->with('product.server')->get();
            $runs = $services->contains(fn ($service) => $service->status === 'active' && $service->product?->server?->extension === 'Paywarr');

            return match (true) {
                $runs && !$setup => [Paywarr::t('See what you can watch'), route('extensions.wizarr.watch')],
                $services->isNotEmpty() => [Paywarr::t('Your subscriptions'), route('services')],
                default => [Paywarr::t('See subscriptions'), route('home') . '#subscriptions'],
            };
        } catch (Throwable $e) {
            return []; // the text is enough
        }
    }

    public static function html(string $page, array $data, ?string $shared = null): HtmlString
    {
        $data += ['title' => '', 'notice' => '', 'error' => '', 't' => fn (string $text, array $replace = []) => Paywarr::t($text, $replace)];

        if (isset($data['body'])) { // made in PHP: its look goes along, whoever prints it
            $data['body'] = '<style>' . file_get_contents(__DIR__ . '/resources/customer.css') . '</style>' . $data['body'];
        }

        return new HtmlString(view()->first(['customer.' . $page, $shared ?? 'wizarr::customer.' . $page], $data)->render());
    }
}
