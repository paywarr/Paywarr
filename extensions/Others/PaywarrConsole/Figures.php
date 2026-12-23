<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Classes\Price;
use App\Enums\InvoiceTransactionStatus;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Read-only sums for the console. Amounts are kept per currency and never added across them. */
final class Figures
{

    public static function currency(): string
    {
        return (string) config('settings.default_currency', 'USD');
    }

    public static function money(float $amount, ?string $code = null): string
    {
        static $currencies = [];
        $code ??= self::currency();
        $currencies[$code] ??= Currency::find($code) ?? new Currency(['code' => $code, 'prefix' => '', 'suffix' => " $code", 'format' => '1,000.00']);

        return (string) new Price(['price' => $amount, 'currency' => $currencies[$code]]);
    }

    /** Main currency first. @param array<string, float> $sums @return list<string> */
    public static function lines(array $sums): array
    {
        $sums = array_filter($sums, fn ($sum) => abs($sum) >= 0.005);
        uksort($sums, fn ($a, $b) => [$a !== self::currency(), $a] <=> [$b !== self::currency(), $b]);

        return $sums ? array_values(array_map(fn ($code) => self::money($sums[$code], $code), array_keys($sums))) : [self::money(0)];
    }

    /** Money received per day, refunds taken off, as Paymenter's own revenue chart counts it. @return array<string, array<string, float>> currency => day => sum */
    public static function received(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = [];
        InvoiceTransaction::query()->join('invoices', 'invoices.id', '=', 'invoice_transactions.invoice_id')
            ->where('invoice_transactions.status', InvoiceTransactionStatus::Succeeded)->where('is_credit_transaction', false)
            ->whereBetween('invoice_transactions.created_at', [$from, $to])
            ->selectRaw('date(invoice_transactions.created_at) as day, invoices.currency_code as code, sum(amount - refunded_amount) as total')
            ->groupBy('day', 'code')->toBase()->get()
            ->each(function ($row) use (&$days) { $days[$row->code][(string) $row->day] = (float) $row->total; });

        return $days;
    }

    /** What active recurring subscriptions renew for, by day. Expected, not promised. @return array<string, array<string, float>> */
    public static function renewals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = [];
        Service::query()->where('status', Service::STATUS_ACTIVE)->whereBetween('expires_at', [$from, $to])
            ->whereHas('plan', fn ($plan) => $plan->where('type', 'recurring'))->whereDoesntHave('cancellation')
            ->toBase()->get(['price', 'quantity', 'currency_code', 'expires_at'])
            ->each(function ($service) use (&$days) {
                $day = substr((string) $service->expires_at, 0, 10);
                $days[$service->currency_code][$day] = ($days[$service->currency_code][$day] ?? 0) + $service->price * max(1, (int) $service->quantity);
            });

        return $days;
    }

    /** Active recurring subscriptions as an amount per month. @param Collection<int, Service>|null $services */
    public static function monthly(?Collection $services = null): array
    {
        $sums = [];
        $services ??= Service::where('status', Service::STATUS_ACTIVE)->with('plan')->get();
        foreach ($services as $service) {
            $plan = $service->plan;
            if ($service->status !== Service::STATUS_ACTIVE || !$plan || $plan->type !== 'recurring') {
                continue;
            }
            $months = max(1, (int) $plan->billing_period) * ['day' => 12 / 365, 'week' => 12 * 7 / 365, 'month' => 1, 'year' => 12][$plan->billing_unit ?: 'month'];
            $sums[$service->currency_code] = ($sums[$service->currency_code] ?? 0) + $service->price * max(1, (int) $service->quantity) / $months;
        }

        return $sums;
    }

    /** Unpaid invoices by how late they are. @return array{total: array, buckets: array<string, array{count: int, sums: array}>} */
    public static function outstanding(): array
    {
        $buckets = array_fill_keys(['Not due', '1–7 days late', '8–30 days late', 'Over 30 days late'], ['count' => 0, 'sums' => []]);
        $total = [];
        foreach (Invoice::where('status', Invoice::STATUS_PENDING)->with(['items', 'transactions', 'currency', 'snapshot'])->lazy(200) as $invoice) {
            $late = $invoice->due_at ? (int) floor($invoice->due_at->diffInDays(now(), false)) : 0;
            $bucket = match (true) { $late < 1 => 'Not due', $late <= 7 => '1–7 days late', $late <= 30 => '8–30 days late', default => 'Over 30 days late' };
            $code = $invoice->currency_code;
            $buckets[$bucket]['count']++;
            $buckets[$bucket]['sums'][$code] = ($buckets[$bucket]['sums'][$code] ?? 0) + (float) $invoice->remaining;
            $total[$code] = ($total[$code] ?? 0) + (float) $invoice->remaining;
        }

        return ['total' => $total, 'buckets' => $buckets];
    }

    public static function sum(array $byCurrency): array
    {
        return array_map(fn (array $days) => array_sum($days), $byCurrency);
    }
}
