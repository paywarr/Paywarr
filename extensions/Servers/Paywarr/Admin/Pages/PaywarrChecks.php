<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use App\Admin\Resources\ProductResource;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Servers\Paywarr\Admin\PaywarrInventory;
use Paymenter\Extensions\Servers\Paywarr\Admin\Standing;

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
        return $schema->components([EmbeddedTable::make()]);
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
                Standing::look();
                $this->resetTable();
            }),
        ];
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
                Action::make('fix')->label('Go there')->icon('ri-arrow-right-line')
                    ->url(fn (array $record) => $record['url'])
                    ->visible(fn (array $record) => $record['url'] !== null && $record['state'] !== 'good'),
            ]);
    }
}
