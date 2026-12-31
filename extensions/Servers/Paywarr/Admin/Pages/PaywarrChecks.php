<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use App\Admin\Resources\GatewayResource;
use App\Admin\Resources\ProductResource;
use App\Models\Gateway;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Servers\Paywarr\Admin\PaywarrInventory;
use Paymenter\Extensions\Servers\Paywarr\Admin\Standing;
use Paymenter\Extensions\Servers\Paywarr\StaffGateways;
use Paymenter\Extensions\Servers\Paywarr\Admin\StatsConnections;

/**
 * Paywarr → Checks: how everything is doing, worst first, each with where to
 * put it right. The list is Standing's; nothing is worked out here.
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

    /** Opening the page looks again; everything it shows comes from Standing. */
    public function mount(): void
    {
        Standing::look();
    }

    public function getSubheading(): string
    {
        $counts = Standing::counts();

        return implode(' · ', [trans_choice('{0} Nothing to fix|{1} One thing to fix|[2,*] :count things to fix', $counts['error']), trans_choice('{0} nothing to look at|{1} one to look at|[2,*] :count to look at', $counts['look']),
            trans_choice('{0} nothing unknown|{1} one unknown|[2,*] :count unknown', $counts['unknown']), trans_choice('{0} none confirmed|{1} one works|[2,*] :count work', $counts['good'])]);
    }

    public function content(Schema $schema): Schema
    {
        $steps = Standing::ready();
        $good = count(array_filter($steps, fn (array $step) => $step['state'] === 'good'));

        return $schema->components([
            Section::make(__('Ready to sell'))->description(__(':good of :all are confirmed.', ['good' => $good, 'all' => count($steps)]))->visible($steps !== [])
                ->schema([Html::make(new HtmlString(view()->file(__DIR__ . '/../../resources/views/admin/ready.blade.php', ['steps' => $steps])->render()))]),
            EmbeddedTable::make(),
        ]);
    }

    private static function staffOnly(string $row): ?Gateway
    {
        $gateway = str_starts_with($row, 'gateway:') ? Gateway::find((int) substr($row, 8)) : null;

        return $gateway !== null && StaffGateways::has($gateway->extension) ? $gateway : null;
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
            $this->moveStats(),
            Action::make('undoStats')->label('Put Paywarr Stats\' addresses back')->icon('ri-arrow-go-back-line')->color('gray')
                ->visible(fn () => StatsConnections::may() && StatsConnections::canUndo())
                ->requiresConfirmation()
                ->modalDescription(__('Paywarr Stats uses its own address and key again, as before the move. A connection that was made stays.'))
                ->action(function (): void {
                    abort_unless(StatsConnections::may(), 403);
                    StatsConnections::undo();
                    Notification::make()->title(__('Put back.'))->success()->send();
                    $this->resetTable();
                }),
            Action::make('refresh')->label('Check again')->icon('ri-refresh-line')->action(function () {
                PaywarrInventory::forget();
                Standing::look();
                $this->resetTable();
            }),
        ];
    }

    /** On top of the page, and on the row that asks for it. */
    private function moveStats(): Action
    {
        return Action::make('moveStats')->label('Move Paywarr Stats\' addresses')->icon('ri-links-line')->color('warning')
            ->visible(fn () => StatsConnections::may() && StatsConnections::movable() !== [])
            ->requiresConfirmation()->modalHeading('One place for each address')
            ->modalDescription(fn () => new HtmlString(implode('<br>', array_map(e(...), [...StatsConnections::plan(), __('The address can be put back here for 30 days. A new connection then stays.')]))))
            ->modalSubmitActionLabel('Move')
            ->action(function (): void {
                abort_unless(StatsConnections::may(), 403);
                StatsConnections::move();
                Notification::make()->title(__('Moved. Paywarr Stats has no address of its own any more.'))->success()->send();
                $this->resetTable();
            });
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn () => array_column(Standing::rows(), null, 'id'))
            ->paginated(false)
            ->recordClasses('wa-check-row')
            ->columns([
                TextColumn::make('state')->label('')->badge()
                    ->formatStateUsing(fn (string $state) => __(Standing::WORDS[$state][0]))
                    ->color(fn (string $state) => Standing::WORDS[$state][2]),
                TextColumn::make('name')->label('Check')->weight('bold')->description(fn (array $record) => $record['says'])->wrap(),
                TextColumn::make('area')->label('Area')->formatStateUsing(fn (string $state) => __(Standing::AREAS[$state]))->visibleFrom('md'),
                TextColumn::make('at')->label('Seen')->formatStateUsing(fn (int $state) => Carbon::createFromTimestamp($state)->diffForHumans())->placeholder('Never')->visibleFrom('md'),
            ])
            ->recordActions([
                Action::make('openToCustomers')->label('Open to customers')->icon('ri-door-open-line')->requiresConfirmation()
                    ->modalDescription(__('Every customer can choose it when they pay, from now on.'))
                    ->visible(fn (array $record) => ($gateway = self::staffOnly($record['id'])) !== null && GatewayResource::canEdit($gateway))
                    ->action(function (array $record): void {
                        $gateway = self::staffOnly($record['id']);
                        abort_unless($gateway !== null && GatewayResource::canEdit($gateway), 403);
                        $why = StaffGateways::open($gateway);
                        $why === null ? Notification::make()->title(__('Customers can pay with it now.'))->success()->send()
                            : Notification::make()->title(__('Still only for staff'))->body(__($why['text'], $why['with']))->danger()->persistent()->send();
                        $this->resetTable();
                    }),
                Action::make('fix')->label('Go there')->icon('ri-arrow-right-line')
                    ->url(fn (array $record) => $record['url'])
                    // A link to this very page would do nothing.
                    ->visible(fn (array $record) => $record['url'] !== null && $record['state'] !== 'good' && !str_ends_with($record['url'], '/' . static::$slug)),
                $this->moveStats()->visible(fn (array $record) => $record['id'] === 'stats:own' && StatsConnections::may() && StatsConnections::movable() !== []),
            ]);
    }
}
