<?php

declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrCrypto\TestnetPolicy;
require __DIR__ . '/../../extensions/Gateways/PaywarrCrypto/TestnetPolicy.php';

$alphabet = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
$encode = static function (string $hrp, array $data, int $constant = 1) use ($alphabet): string {
    $values = array_merge(array_map(static fn ($c) => ord($c) >> 5, str_split($hrp)), [0],
        array_map(static fn ($c) => ord($c) & 31, str_split($hrp)), $data, array_fill(0, 6, 0));
    $chk = 1;
    foreach ($values as $v) {
        $top = $chk >> 25;
        $chk = (($chk & 0x1ffffff) << 5) ^ $v;
        foreach ([0x3b6a57b2,0x26508e6d,0x1ea119fa,0x3d4233dd,0x2a1462b3] as $i => $g) {
            if (($top >> $i) & 1) { $chk ^= $g; }
        }
    }
    $chk ^= $constant;
    for ($i = 0; $i < 6; $i++) { $data[] = ($chk >> (5 * (5-$i))) & 31; }
    return $hrp . '1' . implode('', array_map(static fn ($v) => $alphabet[$v], $data));
};
$address = $encode('tb', array_merge([0], array_fill(0, 32, 3)));
$method = ['id'=>'test-method','symbol'=>'BTC','currency'=>'btc','contract'=>null,'lightning'=>false,
    'payment_address'=>$address,'amount'=>'0.001','required_confirmations'=>2];
$remote = ['payments'=>[$method]];
$pin = TestnetPolicy::pin($remote);
cryptoCheck($pin['address'] === $address && $pin['satoshis'] === 100000, 'pin external testnet quote');
foreach ([
    ['payment_address'=>$encode('bc',array_merge([0],array_fill(0,32,3)))],
    ['payment_address'=>$encode('bcrt',array_merge([0],array_fill(0,32,3)))],
    ['payment_address'=>substr($address,0,-1).($address[-1]==='q'?'p':'q')],
    ['payment_address'=>'tb1invalid'],
    ['symbol'=>'LTC'],['contract'=>'token'],['lightning'=>true],['amount'=>'0.000000001'],
] as $change) {
    cryptoReject(fn () => TestnetPolicy::pin(['payments'=>[array_replace($method,$change)]]), 'reject non-testnet or invalid method');
}
cryptoReject(fn () => TestnetPolicy::pin(['payments'=>[$method,$method]]), 'reject ambiguous checkout');
$attempt = ['provider_id'=>'test-invoice','order_id'=>'pwtest-1','store_id'=>'test-store','price'=>'99.00','currency'=>'DKK'];
$settled = $attempt + ['id'=>'test-invoice','status'=>'complete','exception_status'=>'none','payment_id'=>'test-method',
    'sent_amount'=>'0.001','sent_price'=>'99.00','effective_price'=>'99.00','paid_date'=>'2026-12-14T20:00:00Z',
    'tx_hashes'=>[str_repeat('a',64)],'transactions'=>[['tx_hash'=>str_repeat('a',64),'amount'=>'0.001']],
    'payments'=>[array_replace($method,['confirmations'=>2,'is_used'=>true])]];
cryptoCheck(TestnetPolicy::assess($attempt,$pin,$settled)['state'] === 'test_paid', 'external provider reports paid');
cryptoCheck(TestnetPolicy::assess($attempt,$pin,array_replace($settled,['status'=>'unconfirmed']))['state'] === 'pending', 'pending test payment');
$changed = $settled;
$changed['payments'][0]['payment_address']=$encode('tb',array_merge([0],array_fill(0,32,4)));
cryptoCheck(TestnetPolicy::assess($attempt,$pin,$changed)['state'] === 'review', 'changed test address rejected');
$changed = $settled;
$changed['sent_amount']='0.0009';
cryptoCheck(TestnetPolicy::assess($attempt,$pin,$changed)['state'] === 'review', 'underpayment rejected');
echo "External testnet policy cases passed\n";
