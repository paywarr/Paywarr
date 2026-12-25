<?php

namespace Paymenter\Extensions\Servers\Paywarr;

/** What a product on a Paywarr server is: the setting that makes it so, and what usually goes with it. */
final class ProductKinds
{
    /**
     * kind => name, what it does, the setting that marks it (null: none) with the value to start from, a plan to start
     * from (name and type) and Paymenter's own fields that usually follow. In the order Paywarr reads the marks.
     */
    public const ALL = [
        'access' => ['name' => 'Membership', 'about' => 'Customers can watch for as long as they pay.', 'mark' => null, 'start' => null, 'plan' => ['Monthly', 'recurring'], 'fields' => []],
        'requests' => ['name' => 'Extra requests', 'about' => 'Customers who have used up their requests buy more.', 'mark' => 'extra_requests', 'start' => 1, 'plan' => ['Extra requests', 'one-time'], 'fields' => ['allow_quantity' => 'combined']],
        'gift' => ['name' => 'Gift card', 'about' => 'The buyer gets a code that pays for somebody’s membership.', 'mark' => 'gift_months', 'start' => 1, 'plan' => ['Gift card', 'one-time'], 'fields' => []],
        'trial' => ['name' => 'Free trial', 'about' => 'New customers try it for some days. One trial per customer on each server.', 'mark' => 'trial_days', 'start' => 7, 'plan' => ['Free trial', 'free'], 'fields' => ['per_user_limit' => 1, 'allow_quantity' => 'disabled']],
        'free' => ['name' => 'Free access', 'about' => 'Costs nothing, and ends when the customer does not use it.', 'mark' => 'free_access', 'start' => true, 'plan' => ['Free', 'free'], 'fields' => ['per_user_limit' => 1, 'allow_quantity' => 'disabled']],
    ];

    public static function of(array $settings): string
    {
        foreach (self::ALL as $kind => $about) {
            if ($about['mark'] !== null && (int) ($settings[$about['mark']] ?? 0) > 0) {
                return $kind;
            }
        }

        return 'access';
    }

    /** The settings of a product of this kind: its own mark, and none of the others'. */
    public static function make(string $kind, array $settings): array
    {
        foreach (self::ALL as $name => $about) {
            if ($about['mark'] !== null) {
                $settings[$about['mark']] = $name === $kind ? (($settings[$about['mark']] ?? null) ?: $about['start']) : null;
            }
        }

        return $settings;
    }
}
