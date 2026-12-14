<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DatabaseAttemptStore implements AttemptStore
{
    private const TABLE = 'paywarr_crypto_attempts';

    public function findOrCreate(int $gatewayId, int $invoiceId, array $quote): array
    {
        $key = ['gateway_id' => $gatewayId, 'invoice_id' => $invoiceId];
        $query = DB::table(self::TABLE)->where($key);
        $existing = $query->first();
        if ($existing === null) {
            DB::table(self::TABLE)->insertOrIgnore($key + $quote + [
                'order_id' => 'pw-' . bin2hex(random_bytes(24)), 'state' => 'new',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $existing = $query->first();
        }
        if ($existing === null) {
            throw new RuntimeException('Could not persist payment attempt');
        }
        return (array) $existing;
    }

    public function claim(string $orderId): bool
    {
        return DB::table(self::TABLE)->where('order_id', $orderId)->where('state', 'new')
            ->update(['state' => 'creating', 'updated_at' => now()]) === 1;
    }

    public function bind(string $orderId, string $providerId, ?array $bitcoinPin = null): void
    {
        $count = DB::table(self::TABLE)->where('order_id', $orderId)->where('state', 'creating')
            ->update(['provider_id' => $providerId, 'state' => 'pending', 'updated_at' => now(),
                'bitcoin_pin_json' => $bitcoinPin === null ? null : json_encode($bitcoinPin, JSON_THROW_ON_ERROR),
                'bitcoin_address_hash' => $bitcoinPin === null ? null : hash('sha256', $bitcoinPin['script'])]);
        if ($count !== 1) {
            throw new RuntimeException('Cannot bind payment attempt');
        }
    }

    public function review(string $orderId): void
    {
        DB::table(self::TABLE)->where('order_id', $orderId)->where('state', 'creating')
            ->update(['state' => 'review', 'updated_at' => now()]);
    }
}
