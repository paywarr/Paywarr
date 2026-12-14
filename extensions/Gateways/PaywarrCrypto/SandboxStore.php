<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** The only persistence boundary for sandbox data. Never calls GatewayRuntime. */
final class SandboxStore
{
    private const TABLE = 'paywarr_crypto_sandbox';

    public function create(int $actor, string $price, string $currency): string
    {
        if ($actor < 1) {
            throw new RuntimeException('Staff identity required');
        }
        $case = SandboxSimulation::create($price, $currency);
        DB::table(self::TABLE)->insert($case + ['actor_id' => $actor, 'revision' => 0,
            'created_at' => now(), 'updated_at' => now()]);
        return $case['reference'];
    }

    public function find(int $actor, string $reference): ?array
    {
        if (!preg_match('/\Asandbox-[a-f0-9]{32}\z/', $reference) || $actor < 1) {
            return null;
        }
        $row = DB::table(self::TABLE)->where('actor_id', $actor)->where('reference', $reference)->first();
        return $row === null ? null : (array) $row;
    }

    public function history(int $actor): array
    {
        return DB::table(self::TABLE)->where('actor_id', $actor)->orderByDesc('id')
            ->limit(100)->get()->map(static fn ($row) => (array) $row)->all();
    }

    public function simulate(int $actor, string $reference, string $scenario): array
    {
        $row = $this->find($actor, $reference);
        if ($row === null) {
            throw new RuntimeException('Sandbox payment not found');
        }
        $next = SandboxSimulation::simulate($row, $scenario);
        if ($next === $row) {
            return $row;
        }
        $changed = DB::table(self::TABLE)->where('actor_id', $actor)->where('reference', $reference)
            ->where('revision', $row['revision'])->where('state', 'pending')
            ->update(array_intersect_key($next, array_flip(['scenario', 'state', 'assessment', 'reason'])) +
                ['revision' => DB::raw('revision + 1'), 'updated_at' => now()]);
        if ($changed !== 1) {
            $fresh = $this->find($actor, $reference);
            if ($fresh !== null && $fresh['scenario'] === $scenario) {
                return $fresh;
            }
            throw new RuntimeException('Sandbox payment changed; reload before retrying');
        }
        return $this->find($actor, $reference) ?? throw new RuntimeException('Sandbox payment not found');
    }
}
