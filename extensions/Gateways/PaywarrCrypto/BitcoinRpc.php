<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class BitcoinRpc
{
    /** Deployment-only opt-in. The RPC credentials never enter Paymenter settings. */
    public static function configured(): ?BitcoinVerifier
    {
        if (getenv('PAYWARR_CRYPTO_BITCOIN_AUTO') !== '1') {
            return null;
        }
        $url = getenv('PAYWARR_CRYPTO_BITCOIN_RPC_URL');
        $user = getenv('PAYWARR_CRYPTO_BITCOIN_RPC_USER');
        $password = getenv('PAYWARR_CRYPTO_BITCOIN_RPC_PASSWORD');
        if (!is_string($url) || !is_string($user) || !is_string($password) || $user === '' || $password === '') {
            return null;
        }
        try {
            $url = (new GatewaySettings($url, $url, 'bitcoin', 'placeholder'))->apiUrl;
            $path = parse_url($url, PHP_URL_PATH);
            if (!is_string($path) || !preg_match('~/wallet/[A-Za-z0-9_-]+$~D', $path)) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return new BitcoinVerifier(static function (string $method, array $params) use ($url, $user, $password): array {
            if (!in_array($method, ['getblockchaininfo', 'getwalletinfo', 'getaddressinfo', 'getrawtransaction', 'getblockheader'], true)) {
                throw new RuntimeException('RPC method not permitted');
            }
            try {
                $response = Http::withBasicAuth($user, $password)->asJson()->connectTimeout(3)->timeout(8)
                    ->withOptions(['allow_redirects' => false])->post($url, [
                        'jsonrpc' => '1.0', 'id' => 'paywarr-crypto', 'method' => $method, 'params' => $params,
                    ]);
                $body = $response->json();
                if (!$response->successful() || !is_array($body) || ($body['id'] ?? null) !== 'paywarr-crypto' ||
                    !array_key_exists('error', $body) || $body['error'] !== null || !is_array($body['result'] ?? null)) {
                    throw new RuntimeException('Invalid RPC response');
                }
                return $body['result'];
            } catch (\Throwable) {
                throw new RuntimeException('Independent Bitcoin RPC unavailable');
            }
        });
    }
}
