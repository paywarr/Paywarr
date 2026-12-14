<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use Illuminate\Support\Facades\DB;

final class DatabaseReconciliationStore implements ReconciliationStore
{
    private const TABLE = 'paywarr_crypto_attempts';

    public function find(string $orderId): ?array
    {
        $row = DB::table(self::TABLE)->where('order_id', $orderId)->first();
        if ($row === null) {
            return null;
        }
        $data = (array) $row;
        $data['observation'] = json_decode($data['observation_json'] ?? 'null', true);
        return $data;
    }

    public function observe(array $attempt, array $result): bool
    {
        return DB::table(self::TABLE)->where('order_id', $attempt['order_id'])
            ->where('state', $attempt['state'])->where('observation_version', $attempt['observation_version'])
            ->update([
                'state' => $result['state'], 'observation_json' => json_encode($result, JSON_THROW_ON_ERROR),
                'observation_version' => DB::raw('observation_version + 1'),
                'last_checked_at' => now(), 'updated_at' => now(),
            ]) === 1;
    }

    /** Bounded fair batches for a future scheduled worker; includes missed notifications. */
    public function due(int $limit = 50): array
    {
        return DB::table(self::TABLE)->whereIn('state', ['pending', 'evidence_ready'])
            ->whereNotNull('provider_id')->where(function ($query) {
                $query->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subMinutes(5));
            })->orderByRaw('CASE WHEN last_checked_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('last_checked_at')->orderBy('id')->limit(max(1, min($limit, 100)))
            ->get()->map(static fn ($row) => (array) $row)->all();
    }

    /** Never retry an interrupted creation; an operator must locate the remote order. */
    public function flagInterruptedCreations(): int
    {
        return DB::table(self::TABLE)->where('state', 'creating')->where('updated_at', '<=', now()->subMinutes(10))
            ->update(['state' => 'review', 'observation_json' => '{"state":"review","reason":"interrupted_creation"}',
                'observation_version' => DB::raw('observation_version + 1'), 'updated_at' => now()]);
    }
}
