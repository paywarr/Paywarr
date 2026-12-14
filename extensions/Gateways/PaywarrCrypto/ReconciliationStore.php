<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

interface ReconciliationStore
{
    public function find(string $orderId): ?array;
    public function observe(array $attempt, array $result): bool;
}
