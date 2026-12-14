<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use Closure;
use RuntimeException;

/** Independent, read-only Bitcoin mainnet settlement verifier. */
final class BitcoinVerifier
{
    public function __construct(private readonly Closure $rpc) {}

    /** Snapshot the original provider quote before exposing its checkout URL. */
    public function pin(array $invoice): array
    {
        $methods = $invoice['payments'] ?? [];
        if (!is_array($methods) || count($methods) !== 1 || !is_array($methods[0] ?? null)) {
            throw new RuntimeException('Automatic Bitcoin requires a dedicated single-method store');
        }
        $m = $methods[0];
        if (($m['symbol'] ?? null) !== 'BTC' || strtolower((string) ($m['currency'] ?? '')) !== 'btc' ||
            !array_key_exists('contract', $m) || $m['contract'] !== null || ($m['lightning'] ?? null) !== false ||
            !is_string($m['id'] ?? null) || !is_string($m['payment_address'] ?? null) ||
            !is_int($m['required_confirmations'] ?? null) || $m['required_confirmations'] < 1) {
            throw new RuntimeException('Unsupported Bitcoin method');
        }
        $height = $this->height();
        $script = $this->ownedScript($m['payment_address']);
        $sats = self::sats($m['amount'] ?? null);
        return ['method_id' => $m['id'], 'address' => $m['payment_address'], 'script' => $script,
            'satoshis' => $sats, 'start_height' => $height, 'required_confirmations' => max(6, $m['required_confirmations'])];
    }

    /** Fail closed on RPC outage, chain mismatch, ambiguous or stale evidence. */
    public function verify(array $pin, array $evidence): bool
    {
        try {
            $txid = $evidence['transaction_reference'] ?? '';
            if (($evidence['coin'] ?? null) !== 'BTC' || ($evidence['method_id'] ?? null) !== ($pin['method_id'] ?? null) ||
                ($evidence['receiving_address'] ?? null) !== ($pin['address'] ?? null) ||
                self::sats($evidence['coin_amount'] ?? null) !== ($pin['satoshis'] ?? null) ||
                !is_string($txid) || !preg_match('/\A[a-f0-9]{64}\z/', $txid) ||
                !is_int($pin['start_height'] ?? null) || !is_int($pin['required_confirmations'] ?? null) ||
                !is_int($evidence['required_confirmations'] ?? null)) {
                return false;
            }
            $height = $this->height();
            $script = $this->ownedScript($pin['address']);
            if ($script !== ($pin['script'] ?? null)) {
                return false;
            }
            $required = max(6, $pin['required_confirmations'], $evidence['required_confirmations']);
            $tx = ($this->rpc)('getrawtransaction', [$txid, true]);
            if (($tx['txid'] ?? null) !== $txid || !is_int($tx['confirmations'] ?? null) ||
                $tx['confirmations'] < $required || !is_string($tx['blockhash'] ?? null) ||
                !preg_match('/\A[a-f0-9]{64}\z/', $tx['blockhash']) ||
                !is_array($tx['vin'] ?? null) || $tx['vin'] === [] || !is_array($tx['vout'] ?? null)) {
                return false;
            }
            foreach ($tx['vin'] as $input) {
                if (!is_array($input) || isset($input['coinbase']) || !isset($input['txid'])) {
                    return false;
                }
            }
            $header = ($this->rpc)('getblockheader', [$tx['blockhash'], true]);
            if (($header['hash'] ?? null) !== $tx['blockhash'] || !is_int($header['height'] ?? null) ||
                $header['height'] <= $pin['start_height'] || $header['height'] > $height ||
                !is_int($header['confirmations'] ?? null) || $header['confirmations'] < $required ||
                $height - $header['height'] + 1 < $required) {
                return false;
            }
            $matched = [];
            foreach ($tx['vout'] as $out) {
                if (($out['scriptPubKey']['hex'] ?? null) === $script) {
                    $matched[] = self::rpcSats($out['value'] ?? null);
                }
            }
            // A single exact output; multiple outputs, partial and excess go to review.
            return $matched === [$pin['satoshis']];
        } catch (\Throwable) {
            return false;
        }
    }

    private function height(): int
    {
        $chain = ($this->rpc)('getblockchaininfo', []);
        $wallet = ($this->rpc)('getwalletinfo', []);
        if (($chain['chain'] ?? null) !== 'main' || ($chain['initialblockdownload'] ?? null) !== false ||
            !is_int($chain['blocks'] ?? null) || $chain['blocks'] < 1 || ($chain['headers'] ?? null) !== $chain['blocks'] ||
            ($wallet['private_keys_enabled'] ?? null) !== false) {
            throw new RuntimeException('A synced mainnet watch-only wallet is required');
        }
        return $chain['blocks'];
    }

    private function ownedScript(string $address): string
    {
        if (strlen($address) > 128 || $address === '') {
            throw new RuntimeException('Invalid receiving address');
        }
        $info = ($this->rpc)('getaddressinfo', [$address]);
        $script = $info['scriptPubKey'] ?? null;
        if ((($info['ismine'] ?? null) !== true && ($info['iswatchonly'] ?? null) !== true) ||
            !is_string($script) || !preg_match('/\A(?:[a-f0-9]{2}){2,520}\z/', $script)) {
            throw new RuntimeException('Receiving address is not in the configured wallet');
        }
        return $script;
    }

    private static function sats(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/\A[0-9]{1,3}(?:\.[0-9]{1,8})?\z/', $value)) {
            throw new RuntimeException('Invalid BTC quote');
        }
        $parts = explode('.', $value, 2);
        $sats = (int) $parts[0] * 100000000 + (int) str_pad($parts[1] ?? '', 8, '0');
        if ($sats <= 0 || $sats > 10000000000) {
            throw new RuntimeException('BTC quote outside supported bounds');
        }
        return $sats;
    }

    private static function rpcSats(mixed $value): int
    {
        if (is_string($value)) {
            return self::sats($value);
        }
        if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value) || $value <= 0 || $value > 100) {
            throw new RuntimeException('Invalid RPC amount');
        }
        $scaled = $value * 100000000;
        if (abs($scaled - round($scaled)) > 0.00001) {
            throw new RuntimeException('RPC amount is not a whole satoshi');
        }
        return (int) round($scaled);
    }
}
