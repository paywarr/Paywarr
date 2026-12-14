<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use App\Enums\InvoiceTransactionStatus;
use App\Helpers\ExtensionHelper;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class GatewayRuntime
{
    private const TABLE = 'paywarr_crypto_attempts';

    public static function record(?int $id = null): Gateway
    {
        $query = Gateway::query()->where('extension', 'PaywarrCrypto');
        if ($id !== null) {
            $query->whereKey($id);
        }
        $records = $query->limit(2)->get();
        if ($records->count() !== 1) {
            throw new RuntimeException('Crypto gateway missing or ambiguous');
        }
        return $records->first();
    }

    public static function settings(Gateway $gateway): array
    {
        $values = ExtensionHelper::settingsToArray($gateway->settings);
        $token = $gateway->settings->firstWhere('key', 'api_token');
        if (!$token || !$token->encrypted || !is_string($token->value) || $token->value === '') {
            throw new RuntimeException('An encrypted Bitcart token is required');
        }
        return $values;
    }

    private static function client(int $gatewayId): BitcartClient
    {
        return BitcartClient::http(AdminConfig::settings(self::settings(self::record($gatewayId))));
    }

    public static function sweep(): array
    {
        if (!Schema::hasTable(self::TABLE)) {
            return ['checked' => 0, 'unavailable' => 0, 'interrupted' => 0];
        }
        return (new ReconciliationSweep(new DatabaseReconciliationStore(), self::client(...)))->run();
    }

    /** Only the signed callback or a local operator can request an early refresh. */
    public static function notify(string $orderId): void
    {
        DB::table(self::TABLE)->where('order_id', GatewaySettings::identifier($orderId))
            ->whereIn('state', ['pending', 'evidence_ready'])
            ->update(['last_checked_at' => null]);
    }

    public static function history(int $limit): array
    {
        return DB::table(self::TABLE)->orderByDesc('id')->limit(max(1, min(200, $limit)))->get()
            ->map(static function ($row) {
                $evidence = json_decode($row->observation_json ?? 'null', true);
                return [$row->order_id, $row->invoice_id, $row->state, $row->price, $row->currency,
                    $row->provider_id, $evidence['transaction_reference'] ?? null, $evidence];
            })->all();
    }

    /** Shell-operator approval only, after independently verifying the actual receiving wallet. */
    public static function approve(string $orderId, string $transaction, ?int $actorId = null, ?string $fingerprint = null): void
    {
        $store = new DatabaseReconciliationStore();
        $attempt = $store->find(GatewaySettings::identifier($orderId));
        if ($attempt === null) {
            throw new RuntimeException('Unknown payment attempt');
        }
        if ($attempt['state'] === 'credited' && $attempt['credit_reference'] === hash('sha256', strtolower($transaction))) {
            return;
        }
        if ($attempt['state'] !== 'evidence_ready') {
            throw new RuntimeException('No verified provider evidence available');
        }
        $fingerprint ??= $attempt['observation']['fingerprint'] ?? null;
        if (!is_string($fingerprint) || ($attempt['observation']['fingerprint'] ?? null) !== $fingerprint) {
            throw new RuntimeException('Review evidence changed');
        }
        $client = self::client((int) $attempt['gateway_id']);
        if ((new Reconciliation($store, $client))->check($orderId) !== 'evidence_ready') {
            throw new RuntimeException('Provider evidence changed');
        }
        $attempt = $store->find($orderId);
        if ($attempt === null || ($attempt['observation']['transaction_reference'] ?? null) !== $transaction ||
            ($attempt['observation']['fingerprint'] ?? null) !== $fingerprint) {
            throw new RuntimeException('Transaction reference mismatch');
        }
        $reference = hash('sha256', strtolower($transaction));
        DB::transaction(static function () use ($attempt, $reference, $actorId) {
            // Reserve exactly once. SQLite serializes writers; MariaDB holds the row lock.
            $claimed = DB::table(self::TABLE)->where('id', $attempt['id'])
                ->where('state', 'evidence_ready')->where('observation_version', $attempt['observation_version'])
                ->update(['state' => 'crediting', 'credit_reference' => $reference, 'updated_at' => now()]);
            if ($claimed !== 1) {
                throw new RuntimeException('Payment attempt changed');
            }
            $invoice = Invoice::query()->whereKey($attempt['invoice_id'])->lockForUpdate()->firstOrFail();
            self::record((int) $attempt['gateway_id']);
            if ($invoice->status !== Invoice::STATUS_PENDING ||
                CheckoutPolicy::quote($invoice->currency_code, $invoice->remaining) !== [
                    'currency' => $attempt['currency'], 'price' => $attempt['price'],
                ]) {
                throw new RuntimeException('Invoice balance changed; manual accounting required');
            }
            $transactionId = 'paywarr-crypto-' . $attempt['order_id'];
            if (InvoiceTransaction::query()->where('transaction_id', $transactionId)->exists()) {
                throw new RuntimeException('Existing transaction requires reconciliation');
            }
            // Native model observers activate the paid invoice after commit.
            $invoice->transactions()->create([
                'gateway_id' => $attempt['gateway_id'],
                'amount' => $attempt['price'],
                'status' => InvoiceTransactionStatus::Succeeded,
                'transaction_id' => $transactionId,
                'is_credit_transaction' => false,
            ]);
            $invoice->refresh();
            if ($invoice->status !== Invoice::STATUS_PAID) {
                throw new RuntimeException('Invoice was not marked paid');
            }
            DB::table(self::TABLE)->where('id', $attempt['id'])->update([
                'state' => 'credited', 'approved_at' => now(), 'approved_by' => $actorId, 'updated_at' => now(),
            ]);
        });
    }
}
