<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use App\Helpers\ExtensionHelper;
use App\Models\Property;
use App\Models\Service;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

/**
 * Paywarr → Streams and sharing: the last 30 days of subscriptions that
 * streamed more at once than their product allows (and what was stopped),
 * and Tracearr's own rule breaks (e.g. one account in two places), each
 * with its customer.
 */
class PaywarrSharing extends Page implements HasTable
{
    use \Paymenter\Extensions\Servers\Paywarr\Admin\InPaywarrMenu;

    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-share-line';

    protected static ?string $navigationLabel = 'Streams and sharing';

    protected static ?string $title = 'Streams and sharing';

    protected static ?string $slug = 'paywarr-sharing';

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasPermission('admin.services.view');
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $recent = count(array_filter(self::rows(), fn ($row) => $row['at'] > time() - 7 * 86400));
        } catch (Throwable $e) {
            return null;
        }

        return $recent > 0 ? (string) $recent : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'In the last 7 days';
    }

    public function getSubheading(): ?string
    {
        self::rows();

        return Cache::get('paywarr:admin:sharing:unread') ? 'Tracearr or Tautulli can\'t be read right now, so rule breaks are missing here. Stream limits are complete.' : null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $search, ?array $filters) {
                $kind = $filters['kind']['value'] ?? null;

                return array_filter(self::rows(), fn ($row) => (!$kind || $row['kind'] === $kind)
                    && (!$search || str_contains(strtolower($row['customer'] . ' ' . $row['what'] . ' ' . $row['detail']), strtolower($search))));
            })
            ->paginated([25, 50, 100])
            ->searchable()
            ->columns([
                TextColumn::make('at')->label('When')->formatStateUsing(fn ($state) => date('M j, H:i', (int) $state)),
                TextColumn::make('customer')->label('Customer')
                    ->url(fn (array $record) => $record['user'] ? PaywarrCustomers::getUrl(['customer' => $record['user']]) : null)
                    ->description(fn (array $record) => $record['product']),
                TextColumn::make('kind')->label('Kind')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'limit' ? 'Stream limit' : 'Tracearr rule')
                    ->color(fn (string $state) => $state === 'limit' ? 'warning' : 'danger'),
                TextColumn::make('what')->label('What')->description(fn (array $record) => $record['detail'])->wrap(),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Kind')->options(['limit' => 'Stream limit', 'rule' => 'Tracearr rule']),
            ])
            ->emptyStateHeading('Nothing in the last 30 days')
            ->emptyStateDescription('Set "Max streams at once" on products, and Tracearr or Tautulli in Paywarr Settings. Rules such as sharing between places are made in Tracearr (Tautulli has none).');
    }

    /** Both kinds, newest first, kept 5 minutes. */
    public static function rows(): array
    {
        return Cache::remember('paywarr:admin:sharing', 300, function () {
            $ours = fn () => Service::whereHas('product.server', fn ($query) => $query->where('extension', 'Paywarr'))
                ->with(['product.server', 'product.settings', 'properties', 'user', 'configs.configOption', 'configs.configValue'])->orderBy('id');
            // Only subscriptions that can give a row are read; the menu's badge asks for this in shops of any size.
            $noting = fn (callable $key) => $ours()->where(fn ($query) => $query
                ->whereIn('id', Property::where('model_type', (new Service)->getMorphClass())->where($key('key'))->select('model_id'))
                ->orWhereHas('configs.configOption', $key('env_variable')));
            $rows = [];
            $name = fn ($service) => $service ? (trim(($service->user->first_name ?? '') . ' ' . ($service->user->last_name ?? '')) ?: (string) ($service->user->email ?? '?')) : '';
            foreach ($noting(fn ($column) => fn ($query) => $query->where($column, Paywarr::PROP_STREAMS_OVER))->get() as $service) {
                foreach (json_decode((string) (ExtensionHelper::getServiceProperties($service)[Paywarr::PROP_STREAMS_OVER] ?? '[]'), true) ?: [] as $i => $event) {
                    if ((int) $event['at'] > time() - 30 * 86400) {
                        $rows['l' . $service->id . '-' . $i] = ['at' => (int) $event['at'], 'kind' => 'limit', 'user' => $service->user_id, 'customer' => $name($service),
                            'product' => (string) ($service->product->name ?? '') . ' #' . $service->id,
                            'what' => $event['streams'] . ' streams at once (max ' . $event['max'] . ')',
                            'detail' => ($event['stopped'] ? 'Stopped: ' : 'Over: ') . (implode('; ', $event['which'] ?? []) ?: '—')];
                    }
                }
            }
            $first = $ours()->first();
            $wizarr = $first ? (new Paywarr([]))->forService($first) : new Paywarr([]);
            $breaks = [];
            try {
                $breaks = $wizarr->sharingRows($noting(fn ($column) => fn ($query) => $query->where($column, Paywarr::PROP_USERS)->orWhere($column, 'like', Paywarr::PROP_USERS . ':%'))->lazy());
                Cache::forget('paywarr:admin:sharing:unread');
            } catch (Throwable $e) {
                Log::info('Paywarr: rule breaks could not be read: ' . $e->getMessage());
                Cache::put('paywarr:admin:sharing:unread', true, 360);
            }
            foreach ($breaks as $i => $row) {
                $service = $row['service'];
                $rows['r' . $i] = ['at' => (int) $row['at'], 'kind' => 'rule', 'user' => $service?->user_id, 'customer' => $service ? $name($service) : $row['username'] . ' (no subscription)',
                    'product' => $service ? (string) ($service->product->name ?? '') . ' #' . $service->id : '',
                    'what' => $row['rule'] . ' (' . $row['severity'] . ')', 'detail' => $row['username'] . ' on ' . $row['server']];
            }
            uasort($rows, fn ($a, $b) => $b['at'] <=> $a['at']);

            return $rows;
        });
    }
}
