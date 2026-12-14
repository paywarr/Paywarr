<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

final class Reconciliation
{
    public function __construct(private readonly ReconciliationStore $store, private readonly BitcartClient $client) {}

    /** A notification can only supply an existing local order ID; all evidence is fetched server-side. */
    public function check(string $orderId): string
    {
        try {
            GatewaySettings::identifier($orderId);
        } catch (\InvalidArgumentException) {
            return 'ignored';
        }
        $attempt = $this->store->find($orderId);
        if ($attempt === null || !in_array($attempt['state'], ['pending', 'evidence_ready'], true) ||
            !is_string($attempt['provider_id'] ?? null)) {
            return 'ignored';
        }
        foreach (['store_id' => $this->client->settings->storeId, 'api_url' => $this->client->settings->apiUrl,
            'checkout_url' => $this->client->settings->checkoutUrl] as $key => $value) {
            if (($attempt[$key] ?? null) !== $value) {
                return $this->record($attempt, ['state' => 'review', 'reason' => 'gateway_configuration_changed']);
            }
        }
        try {
            $remote = $this->client->fetch($attempt['provider_id']);
        } catch (\Throwable) {
            // A temporary outage is not a failed payment. Do not lose the attempt or credit anything.
            return $this->record($attempt, ['state' => 'pending', 'reason' => 'provider_unavailable']);
        }
        $result = SettlementAssessment::assess($attempt, $remote);
        if ($attempt['state'] === 'evidence_ready' && $result['state'] === 'pending') {
            $result = ['state' => 'review', 'reason' => 'provider_status_regressed'];
        }
        return $this->record($attempt, $result);
    }

    private function record(array $attempt, array $result): string
    {
        return $this->store->observe($attempt, $result) ? $result['state'] : 'concurrent_change';
    }
}
