<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources\InvoiceResource;
use App\Admin\Resources\InvoiceTransactions\InvoiceTransactionResource;
use App\Admin\Resources\ServiceResource;
use App\Classes\Price;
use App\Enums\AdjustmentNoteStatus;
use App\Enums\InvoiceTransactionStatus;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Paywarr\DailyFigures;

/**
 * Read-only sums for the console, worked out by the database. Amounts are kept per currency and never added
 * across them, and each sum starts from its resource's own query, so what limits a list limits its sum.
 */
final class Figures
{
    /** Seconds a sum over the whole shop is kept, per person. */
    private const KEEP = 30;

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

        return $sums ? array_map(fn ($code) => self::money($sums[$code], $code), array_keys($sums)) : [self::money(0)];
    }

    /** Money received per day, refunds taken off, as Paymenter's own revenue chart counts it. @return array<string, array<string, float>> currency => day => sum */
    public static function received(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return self::kept('received:' . $from->toDateString() . ':' . $to->toDateString(), function () use ($from, $to) {
            $days = [];
            self::payments($from)->where('invoice_transactions.created_at', '<=', $to)
                ->selectRaw('date(invoice_transactions.created_at) as day, invoices.currency_code as code, sum(' . self::net() . ') as total')
                ->groupBy('day', 'code')->toBase()->get()
                ->each(function ($row) use (&$days) { $days[$row->code][(string) $row->day] = (float) $row->total; });

            return $days;
        });
    }

    /** What one customer has paid, ever, counted as received() does. Never kept: it is read right after a payment. @return array<string, array<string, float>> currency => day => sum */
    public static function paidBy(User $user): array
    {
        $days = [];
        // The caller asked for the right to see invoices, which show their payments too.
        foreach (InvoiceTransaction::query()->join('invoices', 'invoices.id', '=', 'invoice_transactions.invoice_id')->where('invoices.user_id', $user->id)
            ->where('invoice_transactions.status', InvoiceTransactionStatus::Succeeded)->where('invoice_transactions.is_credit_transaction', false)
            ->selectRaw('date(invoice_transactions.created_at) as day, invoices.currency_code as code, sum(' . self::net() . ') as total')->groupBy('day', 'code')->toBase()->get() as $row) {
            $days[$row->code][(string) $row->day] = (float) $row->total;
        }

        return $days;
    }

    /**
     * What active recurring subscriptions renew for, by day: each one as often as it falls due in the period, at today's price.
     * Expected, not promised. One that was cancelled does not renew. @return array<string, array<string, float>>
     */
    public static function renewals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return self::kept('renewals:' . $from->toDateString() . ':' . $to->toDateString(), function () use ($from, $to) {
            $days = [];
            $rows = self::recurring()->where('services.expires_at', '<=', $to)->whereDoesntHave('cancellation')
                ->selectRaw('date(services.expires_at) as day, services.currency_code as code, plans.billing_unit as unit, plans.billing_period as period, sum(services.price * services.quantity) as total')
                ->groupBy('day', 'code', 'unit', 'period')->toBase()->get();
            foreach ($rows as $row) {
                // Step by step, as Service::calculateNextDueDate() moves it on.
                for ($day = CarbonImmutable::parse($row->day); $day <= $to; $day = $day->add($row->unit, (int) $row->period)) {
                    if ($day >= $from->startOfDay()) {
                        $days[$row->code][$day->toDateString()] = ($days[$row->code][$day->toDateString()] ?? 0) + (float) $row->total;
                    }
                    if ((int) $row->period < 1) {
                        break;
                    }
                }
            }

            return $days;
        });
    }

    /** Active recurring subscriptions as an amount per month; of the whole shop, or of these. @param Collection<int, Service>|null $services */
    public static function monthly(?Collection $services = null): array
    {
        $rows = $services === null
            ? self::kept('monthly', fn () => self::recurring()->selectRaw('services.currency_code as code, plans.billing_unit as unit, plans.billing_period as period, sum(services.price * services.quantity) as total')
                ->groupBy('services.currency_code', 'plans.billing_unit', 'plans.billing_period')->toBase()->get()->map(fn ($row) => (array) $row)->all())
            : $services->filter(fn ($service) => $service->status === Service::STATUS_ACTIVE && $service->plan?->type === 'recurring')
                ->map(fn ($service) => ['code' => $service->currency_code, 'unit' => $service->plan->billing_unit, 'period' => $service->plan->billing_period, 'total' => $service->price * $service->quantity])->all();
        $sums = [];
        foreach ($rows as $row) {
            $sums[$row['code']] = ($sums[$row['code']] ?? 0) + self::perMonth((float) $row['total'], $row['unit'], $row['period']);
        }

        return $sums;
    }

    public static function subscriptions(): int
    {
        return self::recurring()->count();
    }

    /** Customers with an active recurring subscription. @return list<int> */
    public static function customers(): array
    {
        return self::recurring()->distinct()->orderBy('services.user_id')->toBase()->pluck('services.user_id')->map(fn ($id) => (int) $id)->all();
    }

    public static function perMonth(float $amount, ?string $unit, mixed $period): float
    {
        return DailyFigures::perMonth($amount, $unit, (int) $period);
    }

    /** Products by what they bring in a month, in the shop's own currency. @return list<array{name: string, people: int, total: float}> */
    public static function sellers(): array
    {
        return self::kept('sellers', function () {
            $products = [];
            foreach (self::recurring()->join('products', 'products.id', '=', 'services.product_id')->where('services.currency_code', self::currency())
                ->selectRaw('products.id as id, products.name as name, plans.billing_unit as unit, plans.billing_period as period, count(*) as people, sum(services.price * services.quantity) as total')
                ->groupBy('products.id', 'products.name', 'plans.billing_unit', 'plans.billing_period')->toBase()->get() as $row) {
                $products[$row->id] ??= ['name' => (string) $row->name, 'people' => 0, 'total' => 0.0];
                $products[$row->id]['people'] += (int) $row->people;
                $products[$row->id]['total'] += self::perMonth((float) $row->total, $row->unit, $row->period);
            }
            usort($products, fn ($a, $b) => $b['total'] <=> $a['total']);

            return array_slice($products, 0, 6);
        });
    }

    /**
     * What was received, by product: each payment is shared over its invoice's lines by their price, so the parts always add up
     * to received(). Lines that are no product (credit, a line written by hand) are 0.
     *
     * @return array<int, array{name: string, total: float}> largest first
     */
    public static function products(CarbonImmutable $from, CarbonImmutable $to, string $code): array
    {
        $products = array_map(fn (array $part) => ['name' => $part['name'], 'total' => array_sum($part['days'])], self::productDays($from, $to, $code));
        uasort($products, fn ($a, $b) => $b['total'] <=> $a['total']);

        return $products;
    }

    /** The same by the day of the payment. @return array<int, array{name: string, days: array<string, float>}> */
    public static function productDays(CarbonImmutable $from, CarbonImmutable $to, string $code): array
    {
        return self::kept('product-days:' . $from->toDateString() . ':' . $to->toDateString() . ':' . $code, function () use ($from, $to, $code) {
            $paid = self::payments($from)->where('invoice_transactions.created_at', '<=', $to)->where('invoices.currency_code', $code)
                ->selectRaw('invoice_transactions.invoice_id as invoice_id, date(invoice_transactions.created_at) as day, sum(' . self::net() . ') as total')->groupBy('invoice_transactions.invoice_id', 'day')->toBase();
            $lines = DB::table('invoice_items')->whereIn('invoice_items.invoice_id', DB::query()->fromSub($paid, 'paid')->select('invoice_id'))
                ->leftJoin('service_upgrades', fn ($join) => $join->on('service_upgrades.id', '=', 'invoice_items.reference_id')->where('invoice_items.reference_type', ServiceUpgrade::class))
                ->leftJoin('services', fn ($join) => $join->on('services.id', '=', 'invoice_items.reference_id')->where('invoice_items.reference_type', Service::class))
                ->leftJoin('products', 'products.id', '=', DB::raw('coalesce(services.product_id, service_upgrades.product_id)'))
                ->selectRaw('invoice_items.invoice_id as invoice, products.id as id, products.name as name, sum(invoice_items.price * invoice_items.quantity) as price')
                ->groupBy('invoice_items.invoice_id', 'products.id', 'products.name')->get()->groupBy('invoice');
            $products = [];
            $add = function (int $id, string $name, string $day, float $sum) use (&$products) {
                $products[$id]['name'] = $name;
                $products[$id]['days'][$day] = ($products[$id]['days'][$day] ?? 0) + $sum;
            };
            foreach ($paid->get() as $payment) {
                $of = $lines[$payment->invoice_id] ?? collect();
                $whole = (float) $of->sum('price');
                if ($whole <= 0) {
                    $add(0, '', (string) $payment->day, (float) $payment->total);

                    continue;
                }
                foreach ($of as $line) {
                    $add((int) $line->id, (string) $line->name, (string) $payment->day, $payment->total * $line->price / $whole);
                }
            }

            return $products;
        });
    }

    /** Payment methods by what came in: the six largest since then, or all of a period. @return list<array{name: ?string, payments: int, total: float}> */
    public static function methods(CarbonImmutable $from, ?CarbonImmutable $to = null, ?string $code = null): array
    {
        $code ??= self::currency();

        return self::kept('methods:' . $from->toDateString() . ':' . $to?->toDateString() . ':' . $code, fn () => self::payments($from)->leftJoin('extensions', 'extensions.id', '=', 'invoice_transactions.gateway_id')
            ->where('invoices.currency_code', $code)->when($to, fn ($query) => $query->where('invoice_transactions.created_at', '<=', $to), fn ($query) => $query->limit(6))->selectRaw('extensions.name as name, count(*) as payments, sum(' . self::net() . ') as total')
            ->groupBy('extensions.name')->orderByDesc('total')->toBase()->get()->map(fn ($row) => ['name' => $row->name, 'payments' => (int) $row->payments, 'total' => (float) $row->total])->all());
    }

    /** Unpaid invoices by how late they are; the same amounts as Invoice::remaining. @return array{total: array, buckets: array<string, array{count: int, sums: array}>} */
    public static function outstanding(): array
    {
        return self::kept('outstanding', function () {
            $buckets = array_fill_keys(['Not due', '1–7 days late', '8–30 days late', 'Over 30 days late'], ['count' => 0, 'sums' => []]);
            $total = [];
            // In cents, rounded line by line as the model does. Each table is summed once for the open invoices:
            // Paymenter has no indexes on these columns in SQLite, where a lookup per invoice takes minutes.
            $open = InvoiceResource::getEloquentQuery()->reorder()->where('invoices.status', Invoice::STATUS_PENDING);
            $sums = fn (string $table, string $cents) => DB::table($table)->select('invoice_id')->selectRaw("$cents as cents")->whereIn('invoice_id', (clone $open)->select('invoices.id')->toBase())->groupBy('invoice_id');
            $rows = (clone $open)->select('invoices.currency_code as code')
                ->leftJoinSub($sums('invoice_items', 'sum(round(price * 100) * quantity)'), 'items', 'items.invoice_id', '=', 'invoices.id')
                ->leftJoinSub($sums('invoice_transactions', 'sum(round(amount * 100)' . (self::refunds() ? ' - round(refunded_amount * 100)' : '') . ')')->where('status', InvoiceTransactionStatus::Succeeded->value), 'paid', 'paid.invoice_id', '=', 'invoices.id')
                ->selectRaw('case when invoices.due_at is null or invoices.due_at > ? then 0 when invoices.due_at > ? then 1 when invoices.due_at > ? then 2 else 3 end as late', [now()->subDay(), now()->subDays(8), now()->subDays(31)]);
            if (self::refunds()) {
                $rows->leftJoinSub($sums('adjustment_notes', 'round(sum(amount) * 100)')->where('status', AdjustmentNoteStatus::Active->value), 'notes', 'notes.invoice_id', '=', 'invoices.id');
            }
            $rows->selectRaw('coalesce(items.cents, 0) - coalesce(paid.cents, 0)' . (self::refunds() ? ' + coalesce(notes.cents, 0)' : '') . ' as cents');
            foreach (DB::query()->fromSub($rows, 'open')->selectRaw('code, late, count(*) as invoices, sum(cents) as cents')->groupBy('code', 'late')->get() as $row) {
                $bucket = array_keys($buckets)[(int) $row->late];
                $buckets[$bucket]['count'] += (int) $row->invoices;
                $buckets[$bucket]['sums'][$row->code] = $row->cents / 100;
                $total[$row->code] = ($total[$row->code] ?? 0) + $row->cents / 100;
            }

            return ['total' => $total, 'buckets' => $buckets];
        });
    }

    public static function sum(array $byCurrency): array
    {
        return array_map(fn (array $days) => array_sum($days), $byCurrency);
    }

    /** Paymenter 1.5.9 has no refunds or adjustment notes; 1.6 has both. */
    private static function refunds(): bool
    {
        return class_exists(AdjustmentNoteStatus::class);
    }

    private static function net(): string
    {
        return 'invoice_transactions.amount' . (self::refunds() ? ' - invoice_transactions.refunded_amount' : '');
    }

    private static function payments(CarbonImmutable $from)
    {
        return InvoiceTransactionResource::getEloquentQuery()->reorder()->join('invoices', 'invoices.id', '=', 'invoice_transactions.invoice_id')
            ->where('invoice_transactions.status', InvoiceTransactionStatus::Succeeded)->where('invoice_transactions.is_credit_transaction', false)->where('invoice_transactions.created_at', '>=', $from);
    }

    private static function recurring()
    {
        return ServiceResource::getEloquentQuery()->reorder()->join('plans', 'plans.id', '=', 'services.plan_id')->where('plans.type', 'recurring')->where('services.status', Service::STATUS_ACTIVE);
    }

    private static function kept(string $key, Closure $work): mixed
    {
        return Cache::remember('paywarr-console:' . Auth::id() . ':' . $key, self::KEEP, $work);
    }
}
