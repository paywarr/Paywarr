<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use App\Models\Product;
use App\Models\Server;
use App\Admin\Resources\ProductResource;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Servers\Paywarr\ActionCenter\RetryObservation;
use Paymenter\Extensions\Servers\Paywarr\Admin\PaywarrInventory;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

/**
 * Paywarr → Checks: what might be wrong in the setup, worst first, each with
 * where to fix it (Paywarr::adminHealth()).
 */
class PaywarrChecks extends Page implements HasTable
{
    use \Paymenter\Extensions\Servers\Paywarr\Admin\InPaywarrMenu;

    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-shield-check-line';

    protected static ?string $navigationLabel = 'Checks';

    protected static ?string $title = 'Checks';

    protected static ?string $slug = 'paywarr-checks';

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasPermission('admin.servers.view');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Subscriptions that could not be stopped')->schema([
                Text::make(function (): string {
                    $summary = RetryObservation::summarize(Paywarr::retryPendingSummary(), time());
                    $message = match ($summary['state']) {
                        'attention' => __('Some customers still have access after their subscription was paused or cancelled, because the media server did not accept the change. Paywarr tries again every hour. Check below that every media server answers.'),
                        'stale' => __('Unknown: the hourly run has not reported for over two hours. Check that the scheduler is running.'),
                        'observed_clear' => __('Nothing failed in the last hourly run.'),
                        default => __('Unknown: the hourly run has not reported yet.'),
                    };
                    if ($summary['finished_at'] === null) {
                        return $message;
                    }

                    return $message . ' ' . __('Last run: :time. Stopped on a new try: :done. Still failing: :failed.', ['time' => date('Y-m-d H:i:s', $summary['finished_at']), 'done' => $summary['retried'], 'failed' => $summary['failed']]);
                }),
            ]),
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('setupGuide')->label('Setup guide')->icon('ri-route-line')
                ->modalHeading('Set up a Paywarr product')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close')
                ->modalContent(fn () => view()->file(__DIR__ . '/../../resources/views/admin/setup-guide.blade.php', [
                    'statusUrl' => PaywarrStatus::getUrl(),
                    'productsUrl' => ProductResource::canViewAny() ? ProductResource::getUrl() : null,
                    'invitationsUrl' => PaywarrInvitations::canAccess() ? PaywarrInvitations::getUrl() : null,
                ])),
            Action::make('refresh')->label('Check again')->icon('ri-refresh-line')->action(function () {
                PaywarrInventory::forget();
                $this->resetTable();
            }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn () => self::rows())
            ->paginated(false)
            ->recordClasses('wa-check-row')
            ->columns([
                TextColumn::make('level')->label('')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'error' ? 'Fix' : 'Look')
                    ->color(fn (string $state) => $state === 'error' ? 'danger' : 'warning'),
                TextColumn::make('what')->label('Check')->weight('bold')->description(fn (array $record) => $record['detail'])->wrap(),
            ])
            ->recordActions([
                Action::make('fix')->label('Go there')->icon('ri-arrow-right-line')
                    ->url(fn (array $record) => self::link($record['where']))
                    ->visible(fn (array $record) => self::link($record['where']) !== null),
            ])
            ->emptyStateIcon('ri-shield-check-line')
            ->emptyStateHeading('Everything looks right')
            ->emptyStateDescription('Your media servers answer, and every product and server is set up.');
    }

    /** The checks, keyed for the table. */
    public static function rows(): array
    {
        $servers = Server::where('extension', 'Paywarr')->with('settings')->get();
        $products = Product::whereHas('server', fn ($query) => $query->where('extension', 'Paywarr'))->with(['settings', 'configOptions.children'])->get();
        $rows = (new Paywarr([]))->adminHealth(PaywarrInventory::get(), $servers, $products, PaywarrInventory::services());
        // Nothing to check is not "all set": the dashboard asks for a product too.
        if ($servers->isNotEmpty() && $products->isEmpty()) {
            $rows[] = ['level' => 'warning', 'what' => 'No product yet', 'detail' => 'Customers can buy nothing until a product uses a Paywarr server.', 'where' => 'new-product'];
        }
        $keyed = [];
        foreach ($rows as $i => $row) {
            $keyed['check-' . $i] = ['what' => __($row['what']), 'detail' => __($row['detail'])] + $row;
        }

        return $keyed;
    }

    private static function link(string $where): ?string
    {
        [$kind, $id] = array_pad(explode(':', $where, 2), 2, '');

        return match ($kind) {
            'server' => route('filament.admin.resources.servers.edit', ['record' => $id]),
            'product' => route('filament.admin.resources.products.edit', ['record' => $id]),
            'option' => route('filament.admin.resources.config-options.edit', ['record' => $id]),
            'page' => url('admin/' . $id),
            'new-product' => route('filament.admin.resources.products.create'),
            default => null,
        };
    }
}
