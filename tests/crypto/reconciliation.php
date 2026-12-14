<?php

declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrCrypto\BitcartClient;
use Paymenter\Extensions\Gateways\PaywarrCrypto\SettlementAssessment;
use Paymenter\Extensions\Gateways\PaywarrCrypto\Reconciliation;
use Paymenter\Extensions\Gateways\PaywarrCrypto\ReconciliationStore;
use Paymenter\Extensions\Gateways\PaywarrCrypto\PaymentHistory;

foreach (['SettlementAssessment', 'ReconciliationStore', 'Reconciliation', 'PaymentHistory'] as $class) {
    require __DIR__ . '/../../extensions/Gateways/PaywarrCrypto/' . $class . '.php';
}
$attempt = [
    'order_id' => 'pw-123', 'store_id' => 'shop-1', 'provider_id' => 'bc-123',
    'currency' => 'DKK', 'price' => '99.00', 'state' => 'pending',
    'gateway_id' => 1, 'invoice_id' => 42,
    'api_url' => $settings->apiUrl, 'checkout_url' => $settings->checkoutUrl,
];
$remote = [
    'id' => 'bc-123', 'order_id' => 'pw-123', 'store_id' => 'shop-1',
    'currency' => 'DKK', 'price' => '99.00', 'status' => 'complete',
    'exception_status' => 'none', 'payment_id' => 'method-1',
    'sent_amount' => '0.001', 'sent_price' => '99.00', 'effective_price' => '99.00',
    'paid_date' => '2026-12-14T17:00:00Z', 'tx_hashes' => ['tx1'],
    'transactions' => [['tx_hash' => 'tx1', 'amount' => '0.001']],
    'payments' => [['id' => 'method-1', 'symbol' => 'BTC', 'amount' => '0.001',
        'required_confirmations' => 2, 'confirmations' => 2, 'is_used' => true, 'lightning' => false,
        'payment_address' => 'test-receiving-address', 'wallet' => ['network' => 'bip122:test']]],
];
cryptoCheck(SettlementAssessment::assess($attempt, $remote)['state'] === 'evidence_ready', 'exact payment is a candidate, not a credit');
$evidence = SettlementAssessment::assess($attempt, $remote);
cryptoCheck($evidence['receiving_address'] === 'test-receiving-address' && $evidence['network'] === 'bip122:test', 'review includes receiving address and network');
$bad = $remote;
$bad['payments'][0]['payment_address'] = '';
cryptoCheck(SettlementAssessment::assess($attempt, $bad)['state'] === 'review', 'missing receiving address blocks approval');
foreach ([
    'status' => 'paid', 'exception_status' => 'paid_partial', 'sent_amount' => '0.0009',
    'sent_price' => '98.00', 'effective_price' => '98.00', 'tx_hashes' => [],
    'transactions' => [['tx_hash' => 'tx1', 'amount' => '0.0009']],
    'payment_id' => 'other', 'store_id' => 'other', 'paid_date' => null,
] as $field => $value) {
    cryptoCheck(SettlementAssessment::assess($attempt, array_replace($remote, [$field => $value]))['state'] !== 'evidence_ready', 'reject evidence: ' . $field);
}
cryptoCheck(SettlementAssessment::assess($attempt, array_replace($remote, ['status' => 'pending']))['state'] === 'pending', 'pending remains pending');
cryptoCheck(SettlementAssessment::assess($attempt, array_replace($remote, ['status' => 'expired']))['state'] === 'review', 'expired requires review');
$bad = $remote;
$bad['payments'][0]['required_confirmations'] = 0;
cryptoCheck(SettlementAssessment::assess($attempt, $bad)['state'] === 'review', 'zero confirmations policy rejected');
$bad = $remote;
$bad['payments'][0]['confirmations'] = 1;
cryptoCheck(SettlementAssessment::assess($attempt, $bad)['state'] === 'review', 'reported confirmations below policy rejected');
$bad = $remote;
$bad['payments'][0]['is_used'] = false;
cryptoCheck(SettlementAssessment::assess($attempt, $bad)['state'] === 'review', 'unused payment method rejected');
$bad = $remote;
$bad['transactions'][] = $bad['transactions'][0];
cryptoCheck(SettlementAssessment::assess($attempt, $bad)['state'] === 'review', 'duplicate transaction rejected');

final class FakeReconciliationStore implements ReconciliationStore
{
    public array $row;
    public int $writes = 0;
    public function __construct(array $row) { $this->row = $row; }
    public function find(string $orderId): ?array { return $orderId === $this->row['order_id'] ? $this->row : null; }
    public function observe(array $attempt, array $result): bool
    {
        if ($attempt['state'] !== $this->row['state']) { return false; }
        $this->row['state'] = $result['state'];
        $this->row['observation'] = $result;
        $this->writes++;
        return true;
    }
}
$store = new FakeReconciliationStore($attempt);
$fetches = 0;
$reader = new BitcartClient($settings, function () use (&$fetches, $remote) { $fetches++; return $remote; });
$reconcile = new Reconciliation($store, $reader);
cryptoCheck($reconcile->check('unknown') === 'ignored' && $fetches === 0, 'unknown callback cannot trigger API lookup');
cryptoCheck($reconcile->check('pw-123') === 'evidence_ready' && $fetches === 1, 'fetch and persist evidence');
cryptoCheck($reconcile->check('pw-123') === 'evidence_ready' && $fetches === 2, 'repeat rechecks evidence, does not credit');
$history = PaymentHistory::forCustomer($store->row + ['observation' => []]);
cryptoCheck($history['status'] === 'awaiting_review' && !isset($history['api_url'], $history['store_id'], $history['order_id']), 'customer safe history');
$store->row['state'] = 'credited';
cryptoCheck($reconcile->check('pw-123') === 'ignored' && $fetches === 2, 'credited attempts not mutated');
echo "Crypto reconciliation and history contracts passed\n";
