<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

interface AttemptStore
{
    public function findOrCreate(int $gatewayId, int $invoiceId, array $quote): array;
    public function claim(string $orderId): bool;
    public function bind(string $orderId, string $providerId, ?array $bitcoinPin = null): void;
    public function review(string $orderId): void;
}
