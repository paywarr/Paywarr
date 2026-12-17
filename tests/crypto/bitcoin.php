<?php

declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrCrypto\BitcoinVerifier;
require __DIR__ . '/../../extensions/Gateways/PaywarrCrypto/BitcoinVerifier.php';

$txid = str_repeat('a', 64);
$block = str_repeat('b', 64);
$script = '0014' . str_repeat('c', 40);
$method = ['id' => 'btc-method', 'symbol' => 'BTC', 'currency' => 'btc', 'contract' => null,
    'lightning' => false, 'payment_address' => 'bc1-test-address', 'amount' => '0.00100000',
    'required_confirmations' => 2];
$answers = [
    'getblockchaininfo' => ['chain' => 'main', 'initialblockdownload' => false, 'blocks' => 110, 'headers' => 110],
    'getwalletinfo' => ['private_keys_enabled' => false],
    'getaddressinfo' => ['ismine' => true, 'scriptPubKey' => $script],
    'getrawtransaction' => ['txid' => $txid, 'blockhash' => $block, 'confirmations' => 10,
        'vin' => [['txid' => str_repeat('d', 64)]], 'vout' => [
            ['value' => 0.001, 'scriptPubKey' => ['hex' => $script]],
            ['value' => 0.002, 'scriptPubKey' => ['hex' => 'other']],
        ]],
    'getblockheader' => ['hash' => $block, 'height' => 101, 'confirmations' => 10],
];
$make = static fn (array $map) => new BitcoinVerifier(static fn ($name, $params) => $map[$name]);
$v = $make($answers);
$pin = $v->pin(['payments' => [$method]]);
cryptoCheck($pin['satoshis'] === 100000 && $pin['start_height'] === 110, 'pin original amount and chain height');
$pin['start_height'] = 100;
$evidence = ['coin' => 'BTC', 'coin_amount' => '0.001', 'transaction_reference' => $txid,
    'receiving_address' => $method['payment_address'], 'method_id' => 'btc-method',
    'required_confirmations' => 2];
cryptoCheck($v->verify($pin, $evidence), 'exact confirmed on-chain transfer');
foreach ([
    ['coin' => 'LTC'], ['coin_amount' => '0.0009'], ['receiving_address' => 'different'],
    ['method_id' => 'another'], ['transaction_reference' => 'invalid'], ['required_confirmations' => 11],
] as $change) {
    cryptoCheck(!$v->verify($pin, array_replace($evidence, $change)), 'reject changed provider evidence');
}
foreach ([
    ['getblockchaininfo', ['chain' => 'regtest']],
    ['getblockchaininfo', ['initialblockdownload' => true]],
    ['getblockchaininfo', ['headers' => 111]],
    ['getwalletinfo', ['private_keys_enabled' => true]],
    ['getaddressinfo', ['ismine' => false]],
    ['getrawtransaction', ['confirmations' => 5]],
    ['getrawtransaction', ['vout' => [['value' => 0.0009, 'scriptPubKey' => ['hex' => $script]]]]],
    ['getrawtransaction', ['vout' => [['value' => 0.001, 'scriptPubKey' => ['hex' => 'wrong']]]]],
    ['getrawtransaction', ['vin' => [['coinbase' => 'abc']]]],
    ['getblockheader', ['height' => 100]],
    ['getblockheader', ['confirmations' => -1]],
] as [$call, $change]) {
    $bad = $answers;
    $bad[$call] = array_replace($bad[$call], $change);
    cryptoCheck(!$make($bad)->verify($pin, $evidence), 'reject invalid independent evidence: ' . $call);
}
cryptoReject(fn () => $v->pin(['payments' => [array_replace($method, ['contract' => 'token'])]]), 'reject token');
cryptoReject(fn () => $v->pin(['payments' => [$method, $method]]), 'reject ambiguous original quote');
cryptoReject(fn () => $v->pin(['payments' => [array_replace($method, ['amount' => '0.000000001'])]]), 'reject sub-satoshi quote');
echo "Independent Bitcoin verification cases passed\n";
