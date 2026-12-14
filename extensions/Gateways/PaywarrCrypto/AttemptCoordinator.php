<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use RuntimeException;

final class AttemptCoordinator
{
    public function __construct(private readonly AttemptStore $store, private readonly BitcartClient $client) {}

    /** Called only by an authorized invoice checkout. No Paymenter credit is written here. */
    public function begin(int $gatewayId, int $invoiceId, array $quote, ?\Closure $urlsForOrder = null, ?BitcoinVerifier $bitcoin = null): string
    {
        if ($gatewayId < 1 || $invoiceId < 1 || !is_string($quote['currency'] ?? null) ||
            !preg_match('/\A[A-Z]{3}\z/', $quote['currency']) ||
            !is_string($quote['price'] ?? null) || !preg_match('/\A[0-9]{1,18}(?:\.[0-9]{1,18})?\z/', $quote['price']) ||
            !preg_match('/[1-9]/', $quote['price'])) {
            throw new RuntimeException('Invalid payment quote');
        }
        $snapshot = [
            'currency' => $quote['currency'], 'price' => $quote['price'],
            'store_id' => $this->client->settings->storeId,
            'api_url' => $this->client->settings->apiUrl,
            'checkout_url' => $this->client->settings->checkoutUrl,
        ];
        $attempt = $this->store->findOrCreate($gatewayId, $invoiceId, $snapshot);
        foreach ($snapshot as $field => $value) {
            if (($attempt[$field] ?? null) !== $value) {
                throw new RuntimeException('Payment quote or gateway changed; manual review required');
            }
        }
        if ($attempt['state'] === 'pending' && is_string($attempt['provider_id'])) {
            return $this->client->checkoutUrl($attempt['provider_id']);
        }
        if ($attempt['state'] !== 'new' || !$this->store->claim($attempt['order_id'])) {
            throw new RuntimeException('Payment attempt already in progress or requires review');
        }
        try {
            $remote = $this->client->create($attempt, $urlsForOrder ? $urlsForOrder($attempt['order_id']) : []);
            $pin = $bitcoin?->pin($remote);
            $this->store->bind($attempt['order_id'], $remote['id'], $pin);
            return $this->client->checkoutUrl($remote['id']);
        } catch (\Throwable) {
            $this->store->review($attempt['order_id']);
            throw new RuntimeException('Payment attempt uncertain; manual review required');
        }
    }
}
