<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

final class PaymentHistory
{
    /** Caller must scope attempts to the authenticated invoice owner before projection. */
    public static function forCustomer(array $attempt): array
    {
        $evidence = is_array($attempt['observation'] ?? null) ? $attempt['observation'] : [];
        return [
            'invoice_id' => $attempt['invoice_id'],
            'currency' => $attempt['currency'],
            'price' => $attempt['price'],
            'status' => match ($attempt['state']) {
                'credited' => 'paid',
                'review', 'evidence_ready' => 'awaiting_review',
                default => 'pending',
            },
            'coin' => $evidence['coin'] ?? null,
            'coin_amount' => $evidence['coin_amount'] ?? null,
            'transaction_reference' => $evidence['transaction_reference'] ?? null,
        ];
    }
}
