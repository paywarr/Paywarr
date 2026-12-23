<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Resources\GatewayResource;
use App\Admin\Resources\InvoiceResource;
use App\Admin\Resources\InvoiceTransactions\InvoiceTransactionResource;
use App\Enums\InvoiceTransactionStatus;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\PaywarrConsole\Figures;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;

/** What is owed, what came in and through what, over Paymenter's own invoice table. */
class Money extends Page implements HasTable
{
    use InConsole, InteractsWithTable;

    protected static ?string $slug = 'money';

    protected static ?string $title = 'Money';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-wallet-3-line';

    protected string $view = 'paywarr-console::money';

    /** Which invoices: a key of LATE, or all. */
    #[Url(as: 'due', except: 'all')]
    public string $bucket = 'all';

    public const LATE = ['Not due' => [null, 0], '1–7 days late' => [1, 7], '8–30 days late' => [8, 30], 'Over 30 days late' => [31, null]];

    public static function canAccess(): bool
    {
        return InvoiceResource::canViewAny();
    }

    public function pick(string $bucket): void
    {
        $this->bucket = $this->bucket === $bucket || !isset(self::LATE[$bucket]) ? 'all' : $bucket;
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return InvoiceResource::table($table->query(function () {
            $query = Invoice::query();
            if ($range = self::LATE[$this->bucket] ?? null) {
                $query->where('status', Invoice::STATUS_PENDING)
                    ->when($range[0] !== null, fn ($q) => $q->where('due_at', '<=', now()->subDays($range[0])), fn ($q) => $q->where(fn ($q) => $q->whereNull('due_at')->orWhere('due_at', '>', now()->subDay())))
                    ->when($range[1] !== null && $range[0] !== null, fn ($q) => $q->where('due_at', '>', now()->subDays($range[1] + 1)));
            }

            return $query;
        }))->recordUrl(fn (Invoice $record) => InvoiceResource::canEdit($record) ? InvoiceResource::getUrl('edit', ['record' => $record]) : null);
    }

    protected function getViewData(): array
    {
        $now = CarbonImmutable::now();
        $data = ['outstanding' => Figures::outstanding(), 'methods' => null];
        if (InvoiceTransactionResource::canViewAny()) {
            $data['month'] = Figures::sum(Figures::received($now->startOfMonth(), $now));
            $data['last'] = Figures::sum(Figures::received($now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()));
            $data['monthly'] = Figures::monthly();
            $data['methods'] = InvoiceTransaction::query()->join('invoices', 'invoices.id', '=', 'invoice_transactions.invoice_id')->leftJoin('extensions', 'extensions.id', '=', 'invoice_transactions.gateway_id')
                ->where('invoice_transactions.status', InvoiceTransactionStatus::Succeeded)->where('is_credit_transaction', false)->where('invoice_transactions.created_at', '>=', $now->subDays(90))
                ->where('invoices.currency_code', Figures::currency())->selectRaw('extensions.name as name, count(*) as payments, sum(amount - refunded_amount) as total')->groupBy('extensions.name')->orderByDesc('total')->limit(6)->toBase()->get();
        }
        $data['mayMethods'] = GatewayResource::canViewAny();

        return $data;
    }
}
