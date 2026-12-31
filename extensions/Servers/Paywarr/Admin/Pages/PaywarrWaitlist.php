<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use App\Models\Product;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

/**
 * Paywarr → Waiting list: who waits for a seat on a sold-out product, and
 * who was mailed that a seat is free.
 */
class PaywarrWaitlist extends Page implements HasTable
{
    use \Paymenter\Extensions\Servers\Paywarr\Admin\InPaywarrMenu;

    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-time-line';

    protected static ?string $navigationLabel = 'Waiting list';

    protected static ?string $title = 'Waiting list';

    protected static ?string $slug = 'paywarr-waitlist';

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasPermission('admin.services.view');
    }

    public function getSubheading(): ?string
    {
        return 'When a product is sold out, visitors can join this list. When there are seats again, as many as there are free seats get a mail, in turn; ' . Paywarr::WAITLIST_HOLD_HOURS . ' hours later, if a seat is still free, the next. The shop is open to everyone then, so it is first come. Those who order leave the list by themselves.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->seats(), EmbeddedTable::make()]);
    }

    /** What decides when the list opens: the maximum of each media server, and how close it is. */
    private function seats(): Section
    {
        $rows = PaywarrCapacity::rows();
        $silent = count(array_diff_key(Paywarr::capacityLimits(), $rows));
        $entries = [];
        foreach (array_values($rows) as $n => $row) {
            $products = implode(', ', $row['products']);
            [$says, $color] = match (true) {
                $row['max'] === null => [__('No maximum'), 'gray'],
                $row['free'] === 0 => [__('Full: :used of :max', ['used' => $row['used'], 'max' => $row['max']]), 'danger'],
                default => [__(':used of :max in use, :free free', ['used' => $row['used'], 'max' => $row['max'], 'free' => $row['free']]), $row['free'] <= 3 ? 'warning' : 'success'],
            };
            $entries[] = TextEntry::make("seats_$n")->label($row['name'])->state($says)->badge()->color($color)->helperText(match (true) {
                $products === '' => __('No product gives access to it.'),
                $row['max'] === null => __('Sold by each product\'s own In stock: :products', ['products' => $products]),
                $row['free'] === 0 => __('Sold out, and takes names: :products', ['products' => $products]),
                default => __('Products: :products', ['products' => $products]),
            });
        }
        foreach (Product::whereNotNull('stock')->whereHas('server', fn ($q) => $q->where('extension', 'Paywarr'))->orderBy('name')->get() as $product) {
            if (!Paywarr::stockIsManaged((int) $product->id)) {
                $entries[] = TextEntry::make("stock_$product->id")->label($product->name)->badge()
                    ->state($product->stock > 0 ? __(':count in stock', ['count' => $product->stock]) : __('Sold out'))->color(match (true) { $product->stock <= 0 => 'danger', $product->stock <= 3 => 'warning', default => 'success' })
                    ->helperText($product->hidden ? __('Not in the shop.') : __('The number is on the product.'));
            }
        }
        if ($silent > 0) {
            $entries[] = TextEntry::make('seats_silent')->label(__('Does not answer'))->state(__('Unknown'))->badge()->color('gray')
                ->helperText(trans_choice('{1} One media server with a maximum cannot be counted right now.|[2,*] :count media servers with a maximum cannot be counted right now.', $silent));
        }

        return Section::make(__('When the list opens'))
            ->description(__('A product is sold out when one of its media servers is full, or when its own In stock is 0. One of the two is enough. A maximum counts users, unused invitations and unpaid orders.'))
            ->headerActions([Action::make('capacity')->label(__('Set maximum'))->icon('ri-group-line')->color('gray')->url(PaywarrCapacity::getUrl())])
            ->schema($entries ?: [TextEntry::make('seats_none')->hiddenLabel()->state(__('No media server can be counted right now.'))])
            ->columns(['md' => 2, 'xl' => 3]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function () {
                $rows = Paywarr::waitlist();
                uasort($rows, fn ($a, $b) => [$a['product'], $a['at']] <=> [$b['product'], $b['at']]);

                return $rows;
            })
            ->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('product')->label('Product')->formatStateUsing(fn ($state) => Product::find((int) $state)?->name ?? '#' . $state),
                TextColumn::make('email')->label('Email')->url(fn (array $record) => $record['user'] ? PaywarrCustomers::getUrl(['customer' => $record['user']]) : null),
                TextColumn::make('at')->label('Joined')->formatStateUsing(fn ($state) => date('M j, H:i', (int) $state)),
                TextColumn::make('mailed')->label('Seat offered')->placeholder('Waiting')->badge()->color('success')
                    ->formatStateUsing(fn ($state) => 'Mailed ' . date('M j, H:i', (int) $state)),
            ])
            ->recordActions([
                Action::make('mail')->label('Offer a seat now')->icon('ri-mail-send-line')->requiresConfirmation()
                    ->modalDescription('Mails them that a seat is free, even if the product is still full. Make a seat first (In stock on the product, or the maximum of its media server), or they can\'t order.')
                    ->visible(fn () => (bool) Auth::user()?->hasPermission('admin.services.update'))
                    ->action(function (array $record) {
                        $all = Paywarr::waitlist();
                        if ((new Paywarr([]))->mailWaitlistSeat($record)) {
                            $all[$record['id']]['mailed'] = time();
                            Paywarr::storePut('waitlist', $all);
                            Notification::make()->title('Mailed')->success()->send();
                        } else {
                            Notification::make()->title('Not sent')->danger()->send();
                        }
                        $this->resetTable();
                    }),
                Action::make('remove')->label('Remove')->icon('ri-delete-bin-line')->color('danger')->requiresConfirmation()
                    ->visible(fn () => (bool) Auth::user()?->hasPermission('admin.services.update'))
                    ->action(function (array $record) {
                        Paywarr::leaveWaitlist($record['id']);
                        $this->resetTable();
                    }),
            ])
            ->emptyStateHeading('Nobody is waiting')
            ->emptyStateDescription('The list opens on a product\'s page when it is sold out.');
    }
}
