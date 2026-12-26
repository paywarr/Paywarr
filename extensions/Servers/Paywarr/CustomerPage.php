<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use Illuminate\Support\HtmlString;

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

    public static function html(string $page, array $data, ?string $shared = null): HtmlString
    {
        $data += ['title' => '', 'notice' => '', 'error' => '', 't' => fn (string $text, array $replace = []) => Paywarr::t($text, $replace)];

        return new HtmlString(view()->first(['customer.' . $page, $shared ?? 'wizarr::customer.' . $page], $data)->render());
    }
}
