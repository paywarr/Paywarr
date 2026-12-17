<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use Closure;

/** Callable worker; deliberately not registered with Paymenter until installation is safe. */
final class ReconciliationSweep
{
    public function __construct(private readonly DatabaseReconciliationStore $store, private readonly Closure $clientForGateway, private readonly ?Closure $autoApprove = null) {}

    public function run(int $limit = 50): array
    {
        $stats = ['interrupted' => $this->store->flagInterruptedCreations(), 'checked' => 0, 'unavailable' => 0, 'auto_credited' => 0];
        foreach ($this->store->due($limit) as $attempt) {
            try {
                $client = ($this->clientForGateway)((int) $attempt['gateway_id']);
                if (!$client instanceof BitcartClient) {
                    throw new \RuntimeException('Gateway unavailable');
                }
                $state = (new Reconciliation($this->store, $client))->check($attempt['order_id']);
                if ($state === 'evidence_ready' && $this->autoApprove !== null) {
                    // A verification outage must not destroy reviewable evidence.
                    try {
                        if (($this->autoApprove)($attempt['order_id'])) { $stats['auto_credited']++; }
                    } catch (\Throwable) { /* Leave the attempt for the next sweep or staff review. */ }
                }
                $stats['checked']++;
            } catch (\Throwable) {
                $this->store->observe($attempt, ['state' => 'review', 'reason' => 'gateway_or_worker_unavailable']);
                $stats['unavailable']++;
            }
        }
        return $stats;
    }
}
