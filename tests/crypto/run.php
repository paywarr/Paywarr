<?php

declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrCrypto\InvoiceVerification;

require __DIR__ . '/../../extensions/Gateways/PaywarrCrypto/InvoiceVerification.php';

$expected = ['id' => 'bc-123', 'store_id' => 'shop-1', 'order_id' => 'pw-42', 'currency' => 'DKK', 'price' => '99.00'];
$complete = $expected + ['status' => 'complete'];
$cases = [
    'matching completed invoice' => [$expected, $complete, true],
    'equivalent decimal strings' => [$expected, array_replace($complete, ['price' => '099.000']), true],
    'pending payment' => [$expected, array_replace($complete, ['status' => 'pending']), false],
    'unconfirmed payment' => [$expected, array_replace($complete, ['status' => 'paid']), false],
    'expired payment' => [$expected, array_replace($complete, ['status' => 'expired']), false],
    'wrong provider invoice' => [$expected, array_replace($complete, ['id' => 'bc-999']), false],
    'wrong store' => [$expected, array_replace($complete, ['store_id' => 'shop-2']), false],
    'wrong order' => [$expected, array_replace($complete, ['order_id' => 'pw-43']), false],
    'wrong currency' => [$expected, array_replace($complete, ['currency' => 'USD']), false],
    'underpayment quote' => [$expected, array_replace($complete, ['price' => '98.99']), false],
    'overpayment quote' => [$expected, array_replace($complete, ['price' => '99.01']), false],
    'floating point price' => [$expected, array_replace($complete, ['price' => 99.0]), false],
    'scientific notation price' => [$expected, array_replace($complete, ['price' => '9.9e1']), false],
    'missing order' => [$expected, array_diff_key($complete, ['order_id' => true]), false],
    'zero invoice' => [array_replace($expected, ['price' => '0']), array_replace($complete, ['price' => '0.00']), false],
    'empty store' => [array_replace($expected, ['store_id' => '']), array_replace($complete, ['store_id' => '']), false],
];
foreach ($cases as $name => [$local, $remote, $want]) {
    if (InvoiceVerification::matches($local, $remote) !== $want) {
        fwrite(STDERR, "FAIL: $name\n");
        exit(1);
    }
}
echo count($cases) . " crypto verification cases passed\n";

require __DIR__ . '/provider.php';

require __DIR__ . '/reconciliation.php';

require __DIR__ . '/checkout.php';

require __DIR__ . '/bitcoin.php';

require __DIR__ . '/btcpay.php';

require __DIR__ . '/btcpay-refunds.php';

require __DIR__ . '/moneropay.php';

require __DIR__ . '/moneropay-client.php';

require __DIR__ . '/moneropay-quote.php';

require __DIR__ . '/moneropay-wallet.php';

require __DIR__ . '/moneropay-deadline.php';

require __DIR__ . '/moneropay-rpc.php';

require __DIR__ . '/moneropay-live.php';

require __DIR__ . '/moneropay-config.php';

require __DIR__ . '/moneropay-overview.php';
