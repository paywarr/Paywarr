<?php

declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrCrypto\GatewaySettings;
use Paymenter\Extensions\Gateways\PaywarrCrypto\BitcartClient;
use Paymenter\Extensions\Gateways\PaywarrCrypto\AttemptCoordinator;
use Paymenter\Extensions\Gateways\PaywarrCrypto\AttemptStore;

foreach (['GatewaySettings', 'BitcartClient', 'AttemptStore', 'AttemptCoordinator'] as $class) {
    require __DIR__ . '/../../extensions/Gateways/PaywarrCrypto/' . $class . '.php';
}
function cryptoCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
function cryptoReject(callable $fn, string $message): void
{
    try {
        $fn();
    } catch (RuntimeException | InvalidArgumentException $e) {
        return;
    }
    throw new LogicException($message);
}

$settings = new GatewaySettings('https://bitcart.example/api/', 'https://checkout.example/', 'shop-1', 'secret-test-token');
cryptoCheck($settings->apiUrl === 'https://bitcart.example/api', 'normalize API URL');
foreach (['http://bitcart.example', 'https://u:p@bitcart.example', 'https://bitcart.example?a=1', 'https://bitcart.example/#x', "https://bitcart.example/\n"] as $bad) {
    cryptoReject(fn () => new GatewaySettings($bad, 'https://checkout.example', 'shop-1', 'token'), 'reject unsafe URL');
}
cryptoReject(fn () => new GatewaySettings('https://bitcart.example', 'https://checkout.example', 'shop/1', 'token'), 'reject store ID');
cryptoReject(fn () => new GatewaySettings('https://bitcart.example', 'https://checkout.example', 'shop-1', "token\nx"), 'reject token');
$attempt = ['order_id' => 'pw-123', 'store_id' => 'shop-1', 'currency' => 'DKK', 'price' => '99.00'];
$remote = $attempt + ['id' => 'bc-123', 'status' => 'pending', 'payments' => [['id' => 'method']]];
$calls = [];
$client = new BitcartClient($settings, function ($method, $url, $headers, $body) use (&$calls, $remote) {
    $calls[] = [$method, $url, $headers, $body];
    return str_contains($url, '/stores/') ? ['id' => 'shop-1'] : $remote;
});
cryptoCheck($client->checkConnection(), 'store connection');
cryptoCheck($client->create($attempt) === $remote, 'create returns validated invoice');
cryptoCheck($calls[1][0] === 'POST' && $calls[1][1] === 'https://bitcart.example/api/invoices/order_id/pw-123', 'create path');
cryptoCheck($calls[1][2]['Authorization'] === 'Bearer secret-test-token', 'server-side auth');
cryptoCheck($calls[1][3]['price'] === '99.00', 'exact decimal');
cryptoCheck($client->fetch('bc-123') === $remote, 'fetch known invoice');
cryptoCheck($client->checkoutUrl('bc-123') === 'https://checkout.example/i/bc-123', 'hosted checkout');
cryptoReject(fn () => $client->checkoutUrl('../admin'), 'reject invalid id');
cryptoReject(fn () => $client->create(array_replace($attempt, ['price' => 99.0])), 'reject float');
foreach (['store_id' => 'other', 'order_id' => 'wrong', 'price' => '98.00', 'currency' => 'USD', 'status' => 'complete', 'payments' => []] as $key => $value) {
    $badClient = new BitcartClient($settings, fn () => array_replace($remote, [$key => $value]));
    cryptoReject(fn () => $badClient->create($attempt), 'reject mismatched create ' . $key);
}

class FakeCryptoAttempts implements AttemptStore
{
    public ?array $row = null;
    public function findOrCreate(int $gatewayId, int $invoiceId, array $quote): array
    {
        return $this->row ??= $quote + ['gateway_id' => $gatewayId, 'invoice_id' => $invoiceId, 'order_id' => 'pw-123', 'state' => 'new', 'provider_id' => null];
    }
    public function claim(string $orderId): bool
    {
        if ($this->row['state'] !== 'new') {
            return false;
        }
        $this->row['state'] = 'creating';
        return true;
    }
    public function bind(string $orderId, string $providerId, ?array $bitcoinPin = null): void
    {
        $this->row['provider_id'] = $providerId;
        $this->row['state'] = 'pending';
    }
    public function review(string $orderId): void
    {
        $this->row['state'] = 'review';
    }
}
$store = new FakeCryptoAttempts();
$coordinator = new AttemptCoordinator($store, $client);
$quote = ['currency' => 'DKK', 'price' => '99.00'];
$url = $coordinator->begin(1, 42, $quote);
cryptoCheck($url === 'https://checkout.example/i/bc-123', 'hosted URL after durable binding');
$count = count($calls);
cryptoCheck($coordinator->begin(1, 42, $quote) === $url && count($calls) === $count, 'reuse without another create');
cryptoReject(fn () => $coordinator->begin(1, 42, ['currency' => 'DKK', 'price' => '100.00']), 'changed quote requires review');
$timeoutStore = new FakeCryptoAttempts();
$tries = 0;
$timeoutClient = new BitcartClient($settings, function () use (&$tries) {
    $tries++;
    throw new RuntimeException('network failed');
});
$timeout = new AttemptCoordinator($timeoutStore, $timeoutClient);
cryptoReject(fn () => $timeout->begin(1, 42, $quote), 'network error');
cryptoCheck($timeoutStore->row['state'] === 'review', 'uncertain attempt requires review');
cryptoReject(fn () => $timeout->begin(1, 42, $quote), 'no blind retry');
cryptoCheck($tries === 1, 'no second provider request');
echo "Crypto provider and checkout contract passed\n";
