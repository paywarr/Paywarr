<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio;

use Paywarr\Studio\Audience;
use Paywarr\Studio\Draw;

/**
 * What stands in Studio's preview where the shop itself draws: the cart, the sign-in form, the list of invoices.
 * Made up for the customer in view, so the parts around it can be judged; nothing here is a real customer, price or form.
 */
final class Slots
{
    public static function html(string $slot, Audience $audience): string
    {
        $stage = $audience->stage();
        $rows = fn (string $type, string $variant = '') => Draw::rows($type, $audience->rows($type) ?? [], $variant);
        $line = fn (string $name, string $value = '') => '<li class="pw-studio-row"><span class="pw-studio-grow"><strong>' . e(__($name)) . '</strong></span><span class="pw-studio-value">' . e($value) . '</span></li>';
        $list = fn (string ...$lines) => '<ul class="pw-studio-list-box pw-studio-card">' . implode('', $lines) . '</ul>';
        $field = fn (string $name) => '<p><small>' . e(__($name)) . '</small><span class="slot-field"></span></p>';
        $button = fn (string $name) => '<span class="pw-studio-button pw-studio-filled">' . e(__($name)) . '</span>';

        return match ($slot) {
            'access' => '',
            'products' => '<div class="slot-plans">' . implode('', array_map(fn (array $plan) => '<div class="pw-studio-card"><h2>' . e($plan[0]) . '</h2><p class="pw-studio-figure">' . $plan[1] . '</p><small>' . e(__('per month')) . '</small>' . $button('Choose') . '</div>',
                [['Solo', '$7.00'], ['Family', '$12.00'], ['Business', '$90.00']])) . '</div>',
            'form' => '<div class="pw-studio-card slot-form"><h2>' . e(__('auth.sign_in_title')) . '</h2>' . $field('Email') . $field('Password') . $button('auth.sign_in') . '</div>',
            'cart' => $list($line('Family', '$12.00')),
            'totals' => $list($line('Tax', '$0.00'), $line('Total', '$12.00')),
            'payment' => '<div class="pw-studio-card slot-form">' . $field('Payment method') . $button('Pay') . '</div>',
            'membership' => '<div class="slot-hello"><h1>' . e(__('Hello, Sam')) . '</h1>' . match ($stage) {
                'unpaid' => '<div class="pw-studio-card pw-studio-banner pw-studio-strong"><strong>' . e(__('An invoice is waiting for you')) . '</strong>' . $button('Pay $12.00') . '</div>',
                'expired' => '<div class="pw-studio-card pw-studio-banner"><strong>' . e(__('You have no running subscription')) . '</strong>' . $button('See subscriptions') . '</div>',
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
