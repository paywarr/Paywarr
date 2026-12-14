<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

/** Customer-safe, read-only view of a previously authorized payment attempt. */
final class CheckoutPresentation
{
    /** The caller must authorize invoice ownership and validate the continuation URL. */
    public static function forCustomer(array $attempt, ?string $url): array
    {
        $state = match ($attempt['state'] ?? null) {
            'pending' => 'pending',
            'credited' => 'recorded',
            default => 'review',
        };

        return [
            'state' => $state,
            'price' => $attempt['price'],
            'currency' => $attempt['currency'],
            'order' => $attempt['order_id'],
            'continue_url' => $state === 'pending' ? $url : null,
        ];
    }
}
