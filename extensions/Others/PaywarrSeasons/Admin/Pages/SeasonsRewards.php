<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons\Admin\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\PaywarrSeasons\Admin\InPaywarrMenu;
use Paymenter\Extensions\Others\PaywarrSeasons\Calendar;
use Paymenter\Extensions\Others\PaywarrSeasons\ChristmasCalendar;
use Paymenter\Extensions\Others\PaywarrSeasons\Rewards;
use Throwable;

/**
 * Paywarr: Events → Christmas rewards: the Christmas calendar's reward
 * library. Make, edit, copy, turn off and filter rewards; install the starter
 * library (80 rewards, never over ones you have). A shuffle in the Calendar
 * Builder draws from the active rewards; a planned or given door keeps its
 * own copy, so editing a reward never changes it.
 */
class SeasonsRewards extends Page implements HasTable
{
    use InPaywarrMenu;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-gift-2-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Paywarr: Mail and offers';

    protected static ?int $navigationSort = 1291;

    protected static ?string $navigationLabel = 'Christmas rewards';

    protected static ?string $title = 'Christmas rewards';

    protected static ?string $slug = 'paywarr-seasons-rewards';

    private const COLOURS = ['common' => 'gray', 'uncommon' => 'success', 'rare' => 'info', 'epic' => 'primary', 'legendary' => 'warning'];

    public function getSubheading(): ?string
    {
        $library = ChristmasCalendar::rewards();
        $counts = Rewards::counts($library);

        return count($library) . ' reward(s), active: ' . implode(', ', array_map(fn ($r, $n) => Calendar::RARITIES[$r] . ' ' . $n, array_keys($counts), $counts))
            . '. The Calendar Builder (Christmas calendar) shuffles from the active ones; doors keep their own copy.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')->label('New reward')->icon('ri-add-line')
                ->visible(fn () => self::canEdit())
                ->fillForm(['type' => 'days', 'amount' => 1, 'rarity' => 'common', 'active' => true, 'icon' => '🎁'])
                ->schema(self::fields())
                ->modalHeading('New reward')
                ->modalSubmitActionLabel('Save')
                ->action(fn (array $data) => $this->save($data, null)),
            Action::make('starter')->label('Install the starter library')->icon('ri-download-2-line')->color('gray')
                ->visible(fn () => self::canEdit())
                ->requiresConfirmation()
                ->modalDescription('Adds the 80 starter rewards (40 Common, 18 Uncommon, 12 Rare, 7 Epic, 3 Legendary) that are not in the library yet. Rewards you have, also changed or turned off ones, stay as they are.')
                ->action(function () {
                    abort_unless(self::canEdit(), 403);
                    $added = ChristmasCalendar::installStarter();
                    Notification::make()->title($added ? 'Added ' . $added . ' reward(s)' : 'The starter library is in already')->success()->send();
                    $this->resetTable();
                }),
        ];
    }

    private function save(array $data, ?string $id): void
    {
        abort_unless(self::canEdit(), 403);
        $image = $data['image'] ?? null;
        if (is_array($image)) {
            $image = reset($image) ?: null;
        }
        try {
            ChristmasCalendar::saveReward(['id' => $id ?? '', 'image' => is_string($image) ? $image : '',
                'choices' => array_values(array_map(fn ($c) => ['type' => (string) ($c['type'] ?? ''), 'amount' => (int) ($c['amount'] ?? 0), 'weight' => (int) ($c['weight'] ?? 0)],
                    array_filter((array) ($data['choices'] ?? []), 'is_array')))] + $data);
            Notification::make()->title('Saved')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Not saved')->body('Check the name, the gift and its amount, the rarity, the icon (an emoji) and the value.')->danger()->send();
        }
        $this->resetTable();
    }

    /** The reward form. */
    private static function fields(): array
    {
        $giftTypes = array_intersect_key(Calendar::TYPES, array_flip(Rewards::TYPES));

        return [
            TextInput::make('name')->label('Name')->required()->maxLength(80),
            Textarea::make('description')->label('Description (the text the customer sees)')->maxLength(300)->rows(2),
            Select::make('type')->label('Reward type')->options($giftTypes)->required()->live(),
            TextInput::make('amount')->label(fn ($get) => match ($get('type')) {
                'days' => 'Days', 'requests' => 'Requests (for ' . Calendar::REQUEST_DAYS . ' days)', 'discount', 'friend', 'code' => 'Percent off', default => 'Amount',
            })->numeric()->integer()->minValue(1)->maxValue(fn ($get) => in_array($get('type'), Calendar::PERCENT, true) ? 100 : 365)
                ->required(fn ($get) => !in_array($get('type'), ['note', 'surprise'], true))->hidden(fn ($get) => in_array($get('type'), ['note', 'surprise'], true)),
            Repeater::make('choices')->label('The gifts a surprise draws from')
                ->schema([
                    Select::make('type')->label('Gift')->options(array_diff_key($giftTypes, ['surprise' => 1]))->required(),
                    TextInput::make('amount')->label('Amount')->numeric()->integer()->minValue(0)->maxValue(365)->default(1),
                    TextInput::make('weight')->label('Weight')->numeric()->integer()->minValue(1)->maxValue(100)->default(10)->required(),
                ])->columns(3)->minItems(2)->maxItems(6)->defaultItems(2)
                ->visible(fn ($get) => $get('type') === 'surprise'),
            Select::make('rarity')->label('Rarity')->options(Calendar::RARITIES)->required(),
            TextInput::make('icon')->label('Icon (an emoji)')->maxLength(8),
            FileUpload::make('image')->label('Picture (optional)')->image()
                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/gif', 'image/webp'])
                ->disk('public')->directory(Calendar::IMAGE_DIR)->visibility('public')->maxSize(2048),
            TextInput::make('category')->label('Category')->maxLength(40),
            TagsInput::make('tags')->label('Tags'),
            TextInput::make('value')->label('Value, in free days (for the calendar\'s budget)')->numeric()->minValue(0)->maxValue(10000)
                ->helperText('Empty: worked out from the gift (a day 1, a request 0.3, a percent off 0.3, a friend code\'s percent 0.1).'),
            Toggle::make('active')->label('Active (a shuffle can draw it)'),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $search, ?array $filters) {
                $rows = ChristmasCalendar::rewards();
                $search = mb_strtolower(trim((string) $search));
                $value = fn (string $name) => (string) ($filters[$name]['value'] ?? '');

                return array_filter($rows, fn (array $r) => ($search === '' || str_contains(mb_strtolower($r['name'] . ' ' . $r['description'] . ' ' . $r['category'] . ' ' . implode(' ', $r['tags'])), $search))
                    && ($value('rarity') === '' || $r['rarity'] === $value('rarity'))
                    && ($value('type') === '' || $r['type'] === $value('type'))
                    && ($value('active') === '' || $r['active'] === ($value('active') === '1')));
            })
            ->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('icon')->label(''),
                TextColumn::make('name')->label('Reward')->description(fn (array $record) => $record['description'])->searchable()->wrap(),
                TextColumn::make('rarity')->label('Rarity')->badge()->formatStateUsing(fn ($state) => Calendar::RARITIES[$state] ?? $state)
                    ->color(fn ($state) => self::COLOURS[$state] ?? 'gray'),
                TextColumn::make('type')->label('Reward type and value')
                    ->state(fn (array $record) => match ($record['type']) {
                        'days' => $record['amount'] . ' free day(s)', 'requests' => $record['amount'] . ' free request(s)', 'discount' => $record['amount'] . '% off the next invoice',
                        'code' => 'Code, ' . $record['amount'] . '% off', 'friend' => 'Friend code, ' . $record['amount'] . '% off', 'surprise' => 'Surprise (' . count($record['choices'] ?? []) . ' gifts)',
                        default => 'A greeting',
                    })->description(fn (array $record) => 'Value ' . $record['value'] . ' free days'),
                TextColumn::make('category')->label('Category')->description(fn (array $record) => implode(', ', $record['tags'])),
                IconColumn::make('active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('rarity')->label('Rarity')->options(Calendar::RARITIES),
                SelectFilter::make('type')->label('Reward type')->options(array_intersect_key(Calendar::TYPES, array_flip(Rewards::TYPES))),
                SelectFilter::make('active')->label('Active')->options(['1' => 'Active', '0' => 'Turned off']),
            ])
            ->emptyStateHeading('No rewards yet')
            ->emptyStateDescription('Install the starter library (80 rewards) or make a reward.')
            ->recordActions([
                Action::make('edit')->label('Edit')->icon('ri-pencil-line')
                    ->visible(fn () => self::canEdit())
                    ->fillForm(fn (array $record) => $record)
                    ->schema(self::fields())
                    ->modalHeading(fn (array $record) => $record['name'])
                    ->modalDescription('Doors planned or opened with this reward keep their own copy.')
                    ->modalSubmitActionLabel('Save')
                    ->action(fn (array $record, array $data) => $this->save($data, $record['id'])),
                Action::make('duplicate')->label('Duplicate')->icon('ri-file-copy-line')->color('gray')
                    ->visible(fn () => self::canEdit())
                    ->action(function (array $record) {
                        abort_unless(self::canEdit(), 403);
                        ChristmasCalendar::duplicateReward($record['id']);
                        Notification::make()->title('Copied')->success()->send();
                        $this->resetTable();
                    }),
                Action::make('toggle')->label(fn (array $record) => $record['active'] ? 'Turn off' : 'Turn on')
                    ->icon(fn (array $record) => $record['active'] ? 'ri-eye-off-line' : 'ri-eye-line')->color('gray')
                    ->visible(fn () => self::canEdit())
                    ->action(function (array $record) {
                        abort_unless(self::canEdit(), 403);
                        ChristmasCalendar::setRewardActive($record['id'], !$record['active']);
                        $this->resetTable();
                    }),
            ]);
    }
}
