<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons\Admin\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\PaywarrSeasons\Admin\InPaywarrMenu;
use Paymenter\Extensions\Others\PaywarrSeasons\Calendar;
use Paymenter\Extensions\Others\PaywarrSeasons\ChristmasCalendar;

/**
 * Paywarr: Events → Christmas winners: every door a customer opened in a
 * year, the newest first: who, which door, the reward and its rarity, when,
 * and whether it was given. Read only: a door is opened (and given) once, in
 * one transaction with the customer locked, so there is nothing to give again.
 */
class SeasonsWinners extends Page implements HasTable
{
    use InPaywarrMenu;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-trophy-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Paywarr: Mail and offers';

    protected static ?int $navigationSort = 1292;

    protected static ?string $navigationLabel = 'Christmas winners';

    protected static ?string $title = 'Christmas winners';

    protected static ?string $slug = 'paywarr-seasons-winners';

    private const COLOURS = ['Common' => 'gray', 'Uncommon' => 'success', 'Rare' => 'info', 'Epic' => 'primary', 'Legendary' => 'warning'];

    public function getSubheading(): ?string
    {
        return 'Each door a customer opened, the newest first. A door gives its reward once, when it is opened; this list only shows what happened.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $search, ?array $filters) {
                $value = fn (string $name, string $field = 'value') => (string) ($filters[$name][$field] ?? '');
                $year = (int) ($value('year') ?: ChristmasCalendar::now()->format('Y'));
                $search = mb_strtolower(trim((string) $search));

                return array_filter(ChristmasCalendar::claims($year), fn (array $r) => ($search === '' || str_contains(mb_strtolower($r['email'] . ' ' . $r['user_id'] . ' ' . $r['reward'] . ' ' . $r['status']), $search))
                    && ($value('rarity') === '' || $r['rarity'] === $value('rarity'))
                    && ($value('day') === '' || $r['day'] === (int) $value('day'))
                    && ($value('status') === '' || str_starts_with($r['status'], $value('status'))));
            })
            ->paginated([25, 50, 100])
            ->searchable()
            ->columns([
                TextColumn::make('email')->label('Customer')->description(fn (array $record) => '#' . $record['user_id']),
                TextColumn::make('day')->label('Door'),
                TextColumn::make('reward')->label('Reward')->wrap(),
                TextColumn::make('rarity')->label('Rarity')->badge()->color(fn ($state) => self::COLOURS[$state] ?? 'gray'),
                TextColumn::make('at')->label('Opened')->formatStateUsing(fn ($state) => $state ? date('Y-m-d H:i', (int) $state) : '–'),
                TextColumn::make('status')->label('Status')->wrap(),
            ])
            ->filters([
                SelectFilter::make('year')->label('Year')->options(fn () => array_combine($years = range((int) ChristmasCalendar::now()->format('Y'), max(2024, (int) ChristmasCalendar::now()->format('Y') - 4)), $years)),
                SelectFilter::make('rarity')->label('Rarity')->options(array_combine(Calendar::RARITIES, Calendar::RARITIES)),
                SelectFilter::make('day')->label('Door')->options(array_combine(range(1, 24), range(1, 24))),
                SelectFilter::make('status')->label('Status')->options(['Given' => 'Given', 'Greeting' => 'Greeting', 'Not given' => 'Not given']),
            ])
            ->emptyStateHeading('No doors opened yet')
            ->emptyStateDescription('Opened doors show here, with what each customer got.');
    }
}
