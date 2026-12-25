<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources;
use App\Models\Coupon;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Service;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * What Paymenter's own lists leave out: the price, the server and the state of a product, how much a coupon was
 * used. Added while the console is open; Paymenter's columns stay, the least useful ones behind the column menu.
 */
final class Columns
{
    private const R = 'App\\Admin\\Resources\\';

    /** Why one of Paymenter's lists is empty, and what fills it. */
    public const WHY = [
        self::R . 'ServiceResource' => 'A subscription is made when a customer buys a product. You can also make one by hand.',
        self::R . 'ServiceCancellationResource' => 'When a customer cancels, the date and the reason are shown here.',
        self::R . 'ProductResource' => 'Customers can buy once there is a product with a price.',
        self::R . 'CategoryResource' => 'Categories sort the shop. A product needs one before it can be sold.',
        self::R . 'ConfigOptionResource' => 'Options let customers choose extras, such as more requests or users, when they buy.',
        self::R . 'ServerResource' => 'A server delivers what customers buy. Connect Plex, Jellyfin, Emby or Silo here.',
        self::R . 'CouponResource' => 'A coupon gives a discount at checkout.',
        self::R . 'InvoiceResource' => 'Invoices are made when customers buy and when subscriptions renew.',
        self::R . 'InvoiceTransactions\\InvoiceTransactionResource' => 'A payment is shown here when an invoice is paid.',
        self::R . 'OrderResource' => 'An order is made when a customer checks out.',
        self::R . 'GatewayResource' => 'Customers cannot pay until there is a payment method.',
        self::R . 'TicketResource' => 'Questions from customers are shown here.',
        self::R . 'ApiResource' => 'An API key lets another program read or change the shop.',
        self::R . 'OauthClientResource' => 'Another site can let people sign in with their account here.',
        self::R . 'FailedJobResource' => 'Everything that runs in the background went well.',
        self::R . 'EmailLogResource' => 'Mail the shop sends is shown here.',
    ];

    /** @return array{0: array, 1: array, 2: list<string>, 3: ?\Closure} columns after the first, filters, columns to tuck away, query */
    private static function extra(object $page): array
    {
        $services = Resources\ServiceResource::canAccess();

        return match ($page instanceof ListRecords ? $page::getResource() : null) {
            Resources\ProductResource::class => [array_filter([
                TextColumn::make('price')->state(fn (Product $record) => self::price($record)),
                TextColumn::make('billing')->label('Billed')->state(fn (Product $record) => $record->plans->map(self::period(...))->unique()->values()->all())->listWithLineBreaks()->limitList(2),
                TextColumn::make('server.name')->label('Integration')->placeholder(__('None')),
                TextColumn::make('state')->label('Status')->badge()->state(fn (Product $record) => self::state($record)[0])->color(fn (Product $record) => self::state($record)[1]),
                $services ? TextColumn::make('active_count')->label('Active subscriptions')->alignEnd()->sortable()
                    ->url(fn (Product $record) => Resources\ServiceResource::getUrl('index', ['filters' => ['product' => ['value' => $record->id], 'status' => ['value' => 'active']]])) : null,
            ]), [SelectFilter::make('server')->label('Integration')->relationship('server', 'name')], ['slug', 'category.name'],
                fn (Builder $query) => $query->with(['plans.prices', 'server'])->withCount(['services as active_count' => fn (Builder $query) => $query->where('status', Service::STATUS_ACTIVE)])],
            Resources\CategoryResource::class => [[TextColumn::make('products_count')->label('Products')->alignEnd()->sortable()], [], [], fn (Builder $query) => $query->withCount('products')],
            Resources\ConfigOptionResource::class => [[TextColumn::make('children_count')->label('Choices')->alignEnd()->sortable(), TextColumn::make('products.name')->label('Products')->placeholder(__('None'))->listWithLineBreaks()->limitList(2)],
                [SelectFilter::make('product')->label('Product')->relationship('products', 'name')], [], fn (Builder $query) => $query->withCount('children')],
            Resources\ServiceResource::class => [[TextColumn::make('price')->alignEnd()->sortable()->formatStateUsing(fn ($state, Service $record) => Figures::money((float) $state * $record->quantity, $record->currency_code)),
                TextColumn::make('plan')->label('Billed')->state(fn (Service $record) => $record->plan ? self::period($record->plan) : null)->placeholder('–')], [], [], fn (Builder $query) => $query->with('plan')],
            Resources\CouponResource::class => [[
                TextColumn::make('used')->state(fn (Coupon $record) => __(':used of :all', ['used' => $record->services_count, 'all' => $record->max_uses ?? '∞'])),
                TextColumn::make('expires_at')->label('Expires At')->dateTime()->placeholder(__('No end'))->sortable(),
                TextColumn::make('state')->label('Status')->badge()->state(fn (Coupon $record) => self::coupon($record)[0])->color(fn (Coupon $record) => self::coupon($record)[1]),
            ], [], [], fn (Builder $query) => $query->withCount('services')],
            Resources\GatewayResource::class => [[TextColumn::make('extension')->label('Integration')->color('gray')], [], [], null],
            default => [[], [], [], null],
        };
    }

    public static function columns(\Filament\Tables\Table $table, array $columns): array
    {
        [$more, , $away, $query] = self::extra($table->getLivewire());
        foreach ($columns as $column) {
            if ($column instanceof TextColumn && in_array($column->getName(), $away, true)) {
                $column->toggleable(isToggledHiddenByDefault: true);
            }
        }
        if ($query) {
            $table->modifyQueryUsing($query);
        }

        return [...$columns, ...$more];
    }

    public static function filters(\Filament\Tables\Table $table, array $filters): array
    {
        return [...$filters, ...self::extra($table->getLivewire())[1]];
    }

    public static function why(\Filament\Tables\Table $table): ?string
    {
        $page = $table->getLivewire();

        return match (true) {
            self::narrowed($table) => __('Nothing matches the search, the tab or the filters. Clear them to see everything.'),
            $page instanceof ListRecords && isset(self::WHY[$page::getResource()]) => __(self::WHY[$page::getResource()]),
            default => null,
        };
    }

    /** The next step in an empty list: make the first one. */
    public static function first(\Filament\Tables\Table $table): Action
    {
        $page = $table->getLivewire();
        $of = $page instanceof ListRecords ? $page::getResource() : null;

        return Action::make('make-the-first')->label('Create')->icon('ri-add-line')->url(fn () => $of ? $of::getUrl('create') : null)
            ->visible(fn () => $of && !self::narrowed($table) && $of::hasPage('create') && $of::canCreate());
    }

    private static function narrowed(\Filament\Tables\Table $table): bool
    {
        $page = $table->getLivewire();

        return $table->isFiltered() || (method_exists($page, 'getTableSearch') && filled($page->getTableSearch())) || !in_array($page->activeTab ?? 'all', ['all', ''], true);
    }

    /** The lowest price in the shop's own currency, or in the first there is. */
    private static function price(Product $product): string
    {
        $prices = $product->plans->flatMap(fn (Plan $plan) => $plan->prices->map(fn ($price) => ['code' => $price->currency_code, 'sum' => (float) $price->price]));
        if ($product->plans->contains('type', 'free')) {
            $prices->push(['code' => Figures::currency(), 'sum' => 0.0]);
        }
        if ($prices->isEmpty()) {
            return __('No price');
        }
        $code = $prices->contains('code', Figures::currency()) ? Figures::currency() : $prices->first()['code'];
        $sums = $prices->where('code', $code)->pluck('sum')->unique();
        $least = $sums->min() > 0 ? Figures::money($sums->min(), $code) : __('Free');

        return $sums->count() > 1 ? __('From :price', ['price' => $least]) : $least;
    }

    private static function period(Plan $plan): string
    {
        return match (true) {
            $plan->type === 'free' => __('Free'),
            $plan->type === 'one-time' => __('One Time'),
            (int) $plan->billing_period === 1 => match ($plan->billing_unit) { 'day' => __('Daily'), 'week' => __('Weekly'), 'year' => __('Yearly'), default => __('Monthly') },
            default => match ($plan->billing_unit) { 'day' => __('Every :count days', ['count' => $plan->billing_period]), 'week' => __('Every :count weeks', ['count' => $plan->billing_period]), 'year' => __('Every :count years', ['count' => $plan->billing_period]), default => __('Every :count months', ['count' => $plan->billing_period]) },
        };
    }

    /** @return array{0: string, 1: string} */
    private static function state(Product $product): array
    {
        return match (true) {
            (bool) $product->hidden => ['Hidden', 'gray'],
            $product->plans->isEmpty() => ['No price', 'danger'],
            $product->stock !== null && $product->stock <= 0 => ['Sold out', 'warning'],
            default => ['On sale', 'success'],
        };
    }

    /** @return array{0: string, 1: string} */
    private static function coupon(Coupon $coupon): array
    {
        return match (true) {
            $coupon->expires_at?->isPast() === true => ['Expired', 'gray'],
            $coupon->max_uses !== null && $coupon->services_count >= $coupon->max_uses => ['Used up', 'warning'],
            $coupon->starts_at?->isFuture() === true => ['Planned', 'info'],
            default => ['Active', 'success'],
        };
    }
}
