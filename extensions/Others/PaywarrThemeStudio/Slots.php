<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio;

use Paywarr\Studio\Audience;
use Paywarr\Studio\Draw;

/**
 * What stands in Studio's preview where the shop itself draws: the cart, the sign-in form, the list of invoices.
 * The same inert slots take either demo data or the read-only shop projection.
 */
final class Slots
{
    public static function html(string $slot, Audience $audience, ?array $shelves = null): string
    {
        $stage = $audience->stage();
        $rows = fn (string $type, string $variant = '') => Draw::rows($type, $audience->rows($type) ?? [], $variant);
        $line = fn (string $name, string $value = '') => '<li class="pw-studio-row"><span class="pw-studio-grow"><strong>' . e(__($name)) . '</strong></span><span class="pw-studio-value">' . e($value) . '</span></li>';
        $list = fn (string ...$lines) => '<ul class="pw-studio-list-box pw-studio-card">' . implode('', $lines) . '</ul>';
        $field = fn (string $name) => '<p><small>' . e(__($name)) . '</small><span class="slot-field"></span></p>';
        $button = fn (string $name) => '<span class="pw-studio-button pw-studio-filled">' . e(__($name)) . '</span>';
        $catalog = $shelves ?? [
            ['name' => 'Streaming', 'products' => [
                ['name' => 'Solo', 'price' => '$7.00', 'period' => __('per month')],
                ['name' => 'Family', 'price' => '$12.00', 'period' => __('per month'), 'options' => [
                    ['name' => 'Media server', 'choices' => ['Plex', 'Jellyfin']], ['name' => 'Extra users', 'choices' => ['1 user', '2 users']],
                ]],
            ]],
            ['name' => 'Hosting', 'products' => [['name' => 'Business', 'price' => '$90.00', 'period' => __('per month')]]],
        ];
        $demo = !$audience->readOnly();
        if ($demo) {
            $checkout = $catalog[0]['products'][1];
        } else {
            $available = collect($shelves ?? [])->pluck('products')->flatten(1)->where('available', true);
            $checkout = $available->first(fn ($product) => $product['options'] !== []) ?? $available->first();
        }

        return match ($slot) {
            'access' => '',
            'products' => $catalog ? implode('', array_map(fn (array $group) => '<section><h2>' . e($group['name']) . '</h2><div class="slot-plans">'
                . implode('', array_map(fn (array $plan) => '<div class="pw-studio-card"><h3>' . e($plan['name']) . '</h3><p class="pw-studio-figure">' . e($plan['price'] ?? __('Unavailable')) . '</p><small>' . e($plan['period']) . '</small>' . $button('Choose') . '</div>', $group['products']))
                . '</div></section>', $catalog)) : Draw::note(__('No products to preview')),
            'form' => '<div class="pw-studio-card slot-form"><h2>' . e(__('auth.sign_in_title')) . '</h2>' . $field('Email') . $field('Password') . $button('auth.sign_in') . '</div>',
            'cart' => $checkout ? $list($line($checkout['name'], $checkout['price'] ?? ''), ...array_map(fn (array $option) => $line($option['name'], implode(' · ', $option['choices'])), $checkout['options'] ?? [])) : Draw::note(__('No available products')),
            'totals' => $demo ? $list($line('Tax', '$0.00'), $line('Total', '$12.00')) : ($checkout ? $list($line('Plan price', $checkout['price'] ?? '')) : ''),
            'payment' => '<div class="pw-studio-card slot-form">' . $field('Payment method') . $button('Pay') . '</div>',
            'membership' => '<div class="slot-hello"><h1>' . e($demo ? __('Hello, Sam') : __('Dashboard')) . '</h1>' . match (true) {
                !$demo => $rows('shop.subscriptions'),
                $stage === 'unpaid' => '<div class="pw-studio-card pw-studio-banner pw-studio-strong"><strong>' . e(__('An invoice is waiting for you')) . '</strong>' . $button('Pay $12.00') . '</div>',
                $stage === 'expired' => '<div class="pw-studio-card pw-studio-banner"><strong>' . e(__('You have no running subscription')) . '</strong>' . $button('See subscriptions') . '</div>',
                default => $rows('shop.subscriptions'),
            } . '</div>',
            'extensions' => '',
            'player' => '<h1>' . e(__('Watch')) . '</h1>' . ($stage === 'new' || $stage === 'expired' ? Draw::note(__('There is nothing to watch here yet')) : $rows('media.added', 'posters')),
            'services' => '<h1>' . e(__('Subscriptions')) . '</h1>' . $rows('shop.subscriptions'),
            'invoices' => '<h1>' . e(__('Billing')) . '</h1>' . $rows('shop.invoices'),
            default => '<div class="pw-studio-card">' . e($slot) . '</div>',
        };
    }
}
