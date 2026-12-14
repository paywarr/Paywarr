<?php

declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrCrypto\SandboxSimulation;
require __DIR__ . '/../../extensions/Gateways/PaywarrCrypto/SandboxSimulation.php';

$case = SandboxSimulation::create('99.00', 'DKK');
cryptoCheck(str_starts_with($case['reference'], 'sandbox-') && $case['state'] === 'pending', 'sandbox starts pending with separate reference');
cryptoCheck($case['price'] === '99.00' && $case['currency'] === 'DKK', 'sandbox preserves quote');
foreach ([
    'success' => ['paid', 'evidence_ready'],
    'pending' => ['pending', 'pending'],
    'underpayment' => ['review', 'review'],
    'overpayment' => ['review', 'review'],
    'expired' => ['expired', 'review'],
    'failed' => ['failed', 'review'],
    'wrong_invoice' => ['review', 'review'],
    'provider_offline' => ['pending', 'unavailable'],
] as $scenario => [$state, $assessment]) {
    $result = SandboxSimulation::simulate($case, $scenario);
    cryptoCheck($result['state'] === $state && $result['assessment'] === $assessment, 'sandbox scenario ' . $scenario);
    cryptoCheck($result['reference'] === $case['reference'], 'preserve sandbox identity');
}
$paid = SandboxSimulation::simulate($case, 'success');
cryptoCheck(SandboxSimulation::simulate($paid, 'success') === $paid, 'duplicate simulation idempotent');
cryptoReject(fn () => SandboxSimulation::simulate($paid, 'failed'), 'terminal state cannot be rewritten');
cryptoReject(fn () => SandboxSimulation::simulate($case, 'unknown'), 'unknown scenario rejected');
cryptoReject(fn () => SandboxSimulation::create('-1', 'DKK'), 'negative amount rejected');
cryptoReject(fn () => SandboxSimulation::create('1.001', 'DKK'), 'fractional cent rejected');
cryptoReject(fn () => SandboxSimulation::simulate(array_replace($case, ['reference' => 'pw-real']), 'success'), 'production reference rejected');
echo "Crypto sandbox simulation cases passed\n";
