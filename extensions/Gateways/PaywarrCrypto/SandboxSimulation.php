<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use InvalidArgumentException;
use RuntimeException;

/** Pure simulation: no network, real invoice IDs, wallet addresses or ledger writes. */
final class SandboxSimulation
{
    public const SCENARIOS = [
        'success' => 'Successful payment',
        'pending' => 'Pending confirmation',
        'underpayment' => 'Underpayment',
        'overpayment' => 'Overpayment',
        'expired' => 'Expired payment',
        'failed' => 'Failed payment',
        'wrong_invoice' => 'Wrong invoice reference',
        'provider_offline' => 'Provider unavailable',
    ];

    public static function create(string $price, string $currency): array
    {
        $quote = CheckoutPolicy::quote($currency, $price);
        return $quote + [
            'reference' => 'sandbox-' . bin2hex(random_bytes(16)),
            'state' => 'pending', 'scenario' => null,
            'assessment' => 'pending', 'reason' => 'awaiting_simulation',
        ];
    }

    public static function simulate(array $case, string $scenario): array
    {
        if (!isset(self::SCENARIOS[$scenario]) ||
            !is_string($case['reference'] ?? null) ||
            !preg_match('/\Asandbox-[a-f0-9]{32}\z/', $case['reference'])) {
            throw new InvalidArgumentException('Invalid sandbox scenario or reference');
        }
        $quote = CheckoutPolicy::quote($case['currency'], $case['price']);
        if (($case['state'] ?? null) !== 'pending') {
            if (($case['scenario'] ?? null) === $scenario) {
                return $case;
            }
            throw new RuntimeException('Create a new test payment for another terminal scenario');
        }

        // Deliberately fictitious fixed crypto amount: never display a payable QR/address.
        $expected = $quote + ['provider_id' => $case['reference'], 'order_id' => $case['reference'],
            'store_id' => 'sandbox-only'];
        $remote = $quote + [
            'id' => $case['reference'], 'order_id' => $case['reference'], 'store_id' => 'sandbox-only',
            'status' => 'complete', 'exception_status' => 'none', 'payment_id' => 'sandbox-method',
            'sent_price' => $quote['price'], 'effective_price' => $quote['price'],
            'sent_amount' => '0.001', 'paid_date' => '2000-01-01T00:00:00Z',
            'tx_hashes' => ['sandbox-tx'], 'transactions' => [['tx_hash' => 'sandbox-tx', 'amount' => '0.001']],
            'payments' => [[
                'id' => 'sandbox-method', 'symbol' => 'BTC', 'amount' => '0.001',
                'required_confirmations' => 6, 'confirmations' => 6, 'is_used' => true, 'lightning' => false,
                'payment_address' => 'SIMULATION-NOT-A-WALLET', 'wallet' => ['network' => 'sandbox'],
            ]],
        ];
        switch ($scenario) {
            case 'pending':
                $remote['status'] = 'unconfirmed';
                $remote['payments'][0]['confirmations'] = 1;
                break;
            case 'underpayment':
                $remote['exception_status'] = 'paid_partial';
                $remote['sent_amount'] = '0.0009';
                break;
            case 'overpayment':
                $remote['exception_status'] = 'paid_over';
                $remote['sent_amount'] = '0.0011';
                break;
            case 'expired':
                $remote['status'] = 'expired';
                break;
            case 'failed':
                $remote['status'] = 'invalid';
                break;
            case 'wrong_invoice':
                $remote['id'] = 'sandbox-wrong';
                break;
            case 'provider_offline':
                return array_replace($case, ['scenario' => $scenario, 'state' => 'pending',
                    'assessment' => 'unavailable', 'reason' => 'provider_unavailable']);
        }
        $assessment = SettlementAssessment::assess($expected, $remote);
        $state = match ($assessment['state']) {
            'evidence_ready' => 'paid',
            'pending' => 'pending',
            default => match ($scenario) {
                'expired' => 'expired', 'failed' => 'failed', default => 'review',
            },
        };
        return array_replace($case, ['scenario' => $scenario, 'state' => $state,
            'assessment' => $assessment['state'], 'reason' => $assessment['reason']]);
    }
}
