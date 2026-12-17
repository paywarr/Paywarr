<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

/**
 * An assessment is evidence for review, never authorization to credit an invoice.
 * Bitcart allows manual completion; no independent blockchain verification yet.
 */
final class SettlementAssessment
{
    public static function assess(array $attempt, array $remote): array
    {
        $expected = $attempt;
        $expected['id'] = $attempt['provider_id'] ?? null;
        if (!InvoiceVerification::matches($expected, array_replace($remote, ['status' => 'complete']))) {
            return self::review('invoice_mismatch');
        }
        $status = $remote['status'] ?? null;
        if (($remote['exception_status'] ?? null) !== 'none') {
            return self::review('provider_exception');
        }
        if (in_array($status, ['pending', 'paid', 'unconfirmed', 'confirmed'], true)) {
            return ['state' => 'pending', 'reason' => 'awaiting_completion'];
        }
        if ($status !== 'complete') {
            return self::review('provider_status');
        }
        if (!self::equalPositive($attempt['price'], $remote['sent_price'] ?? null) ||
            !self::equalPositive($attempt['price'], $remote['effective_price'] ?? null) ||
            !is_string($remote['paid_date'] ?? null) || trim($remote['paid_date']) === '') {
            return self::review('settlement_quote_mismatch');
        }
        $methodId = $remote['payment_id'] ?? null;
        if (!is_string($methodId) || $methodId === '' || !is_array($remote['payments'] ?? null)) {
            return self::review('missing_method');
        }
        $methods = array_values(array_filter($remote['payments'], static fn ($m) => is_array($m) && ($m['id'] ?? null) === $methodId));
        if (count($methods) !== 1) {
            return self::review('ambiguous_method');
        }
        $method = $methods[0];
        $symbol = $method['symbol'] ?? null;
        $amount = $remote['sent_amount'] ?? null;
        $address = $method['payment_address'] ?? null;
        $network = $method['wallet']['network'] ?? null;
        if (!is_string($address) || !preg_match('/\A[\x21-\x7e]{1,512}\z/', $address) ||
            ($network !== null && (!is_string($network) || !preg_match('/\A[A-Za-z0-9:_-]{1,128}\z/', $network)))) {
            return self::review('missing_or_invalid_receiving_address');
        }
        if (!is_string($symbol) || !preg_match('/\A[A-Za-z0-9]{1,16}\z/', $symbol) ||
            ($method['lightning'] ?? null) !== false ||
            !is_int($method['required_confirmations'] ?? null) || $method['required_confirmations'] < 1 ||
            !is_int($method['confirmations'] ?? null) || $method['confirmations'] < $method['required_confirmations'] ||
            ($method['is_used'] ?? null) !== true ||
            !self::equalPositive($method['amount'] ?? null, $amount)) {
            return self::review('unsupported_or_inexact_payment');
        }
        // Conservative initial policy: one exact on-chain transfer only.
        // Split payments, Lightning, overpayments and other ambiguous cases are reviewed.
        $hashes = $remote['tx_hashes'] ?? null;
        $transactions = $remote['transactions'] ?? null;
        if (!is_array($hashes) || !array_is_list($hashes) || count($hashes) !== 1 ||
            !is_string($hashes[0]) || !preg_match('/\A[A-Za-z0-9:_-]{1,160}\z/', $hashes[0]) ||
            !is_array($transactions) || !array_is_list($transactions) || count($transactions) !== 1 ||
            !is_array($transactions[0]) || ($transactions[0]['tx_hash'] ?? null) !== $hashes[0] ||
            !self::equalPositive($amount, $transactions[0]['amount'] ?? null)) {
            return self::review('missing_or_ambiguous_transaction');
        }
        $evidence = [
            'state' => 'evidence_ready', 'reason' => 'independent_verification_required',
            'coin' => strtoupper($symbol), 'coin_amount' => $amount, 'method_id' => $methodId,
            'transaction_reference' => $hashes[0],
            'required_confirmations' => $method['required_confirmations'],
            'confirmations' => $method['confirmations'],
            'receiving_address' => $address, 'network' => $network,
        ];
        // Confirmation counts can increase between display and approval. Bind to
        // identity, recipient, value and required threshold, not the current count.
        $evidence['fingerprint'] = hash('sha256', json_encode(array_diff_key($evidence, ['confirmations' => true]), JSON_THROW_ON_ERROR));
        return $evidence;
    }

    private static function equalPositive(mixed $a, mixed $b): bool
    {
        $normalize = static function (mixed $v): ?string {
            if (!is_string($v) || !preg_match('/\A[0-9]{1,36}(?:\.[0-9]{1,36})?\z/', $v)) {
                return null;
            }
            $parts = explode('.', $v, 2);
            $whole = ltrim($parts[0], '0');
            $fraction = rtrim($parts[1] ?? '', '0');
            return ($whole === '' ? '0' : $whole) . ($fraction === '' ? '' : '.' . $fraction);
        };
        $a = $normalize($a);
        return $a !== null && $a !== '0' && $a === $normalize($b);
    }

    private static function review(string $reason): array
    {
        return ['state' => 'review', 'reason' => $reason];
    }
}
