<?php
declare(strict_types=1);

use App\Models\Invoice;
use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Invoke from an already bootstrapped, isolated Paymenter installation.
// This reads local accounting only: it never refreshes providers or proves a real payment.
return static function (int $invoiceId): array {
    if ($invoiceId < 1) {
        throw new InvalidArgumentException('Use a positive test invoice ID.');
    }

    return DB::transaction(static function () use ($invoiceId): array {
        $invoice = Invoice::query()->findOrFail($invoiceId);
        $serviceIds = $invoice->items()->where('reference_type', Service::class)
            ->pluck('reference_id')->filter()->unique()->values();
        $services = DB::table('services')->whereIn('id', $serviceIds)
            ->selectRaw('status, COUNT(*) AS total')->groupBy('status')
            ->pluck('total', 'status')->map(static fn ($n) => (int) $n)->all();
        $attempts = [];
        $claimsAvailable = Schema::hasTable('paywarr_crypto_credit_claims');
        foreach ([
            'BTC' => ['paywarr_btcpay_attempts', 'environment', 'paywarr-btcpay-'],
            'XMR' => ['paywarr_monero_live_attempts', 'network', 'paywarr-moneropay-'],
        ] as $coin => [$table, $networkField, $prefix]) {
            if (!Schema::hasTable($table)) {
                $attempts[$coin] = null;
                continue;
            }
            $rows = DB::table($table)->where('invoice_id', $invoiceId)->orderBy('id')->limit(101)->get();
            if ($rows->count() > 100) {
                throw new RuntimeException('Too many attempts for a bounded evidence report.');
            }
            $attempts[$coin] = $rows->map(static function ($row) use ($coin, $networkField, $prefix, $invoice, $claimsAvailable): array {
                $count = null;
                $required = null;
                if ($coin === 'BTC') {
                    $seen = json_decode((string) $row->observation_json, true);
                    $progress = is_array($seen) && empty($seen['unavailable']) ? ($seen['confirmation_progress'] ?? null) : null;
                    if (is_array($progress) && is_int($progress['count'] ?? null) && $progress['count'] >= 0 &&
                        is_int($progress['required'] ?? null) && $progress['required'] > 0) {
                        $count = $progress['count'];
                        $required = $progress['required'];
                    }
                } else {
                    $count = $row->confirmations === null ? null : (int) $row->confirmations;
                    $required = 10;
                    if (($row->reason ?? null) === 'verification_unavailable') { $count = null; }
                }

                $sandboxProvider = $coin === 'BTC' ? 'btcpay_sandbox' : 'monero_sandbox';
                $liveProvider = $coin === 'BTC' ? 'btcpay' : 'moneropay';
                $claims = $claimsAvailable ? DB::table('paywarr_crypto_credit_claims')
                    ->where('order_id', $row->order_id)->whereIn('provider', [$sandboxProvider, $liveProvider])
                    ->selectRaw('provider, COUNT(*) AS total')->groupBy('provider')
                    ->pluck('total', 'provider')->map(static fn ($n) => (int) $n)->all() : null;

                return [
                    'local_attempt_id' => (int) $row->id,
                    'network' => $row->$networkField,
                    'state' => $row->state,
                    'recorded_confirmations' => $count,
                    'required_confirmations' => $required,
                    'matching_native_transactions' => $invoice->transactions()
                        ->where('gateway_id', $row->gateway_id)->where('transaction_id', $prefix.$row->order_id)->count(),
                    'credit_claims' => $claims === null ? null : array_sum($claims),
                    'sandbox_credit_claims' => $claims === null ? null : ($claims[$sandboxProvider] ?? 0),
                    'live_credit_claims' => $claims === null ? null : ($claims[$liveProvider] ?? 0),
                ];
            })->all();
        }

        return [
            'evidence_scope' => 'local accounting only; not independent provider evidence',
            'invoice_id' => $invoiceId,
            'invoice_status' => $invoice->status,
            'native_transactions' => $invoice->transactions()->count(),
            'service_status_counts' => $services,
            'local_service_ids' => DB::table('services')->whereIn('id', $serviceIds)
                ->orderBy('id')->pluck('id')->map(static fn ($id) => (int) $id)->all(),
            'attempts' => $attempts,
        ];
    });
};
