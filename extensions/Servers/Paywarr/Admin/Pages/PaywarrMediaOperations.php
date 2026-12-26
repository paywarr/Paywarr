<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use App\Exceptions\DisplayException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Servers\Paywarr\MediaFlow;
use Paymenter\Extensions\Servers\Paywarr\RequestSteps;
use Filament\Notifications\Notification;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

class PaywarrMediaOperations extends Page implements HasTable
{
    use InteractsWithTable;
    use \Paymenter\Extensions\Servers\Paywarr\Admin\InPaywarrMenu;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-hard-drive-3-line';

    protected static ?string $navigationLabel = 'Media operations';

    protected static ?string $title = 'Media operations';

    protected static ?string $slug = 'paywarr-media-operations';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return (bool) ($user?->hasPermission('admin.servers.viewAny') || $user?->hasPermission('admin.servers.view'));
    }

    /** Read once for each request of the page. */
    private ?array $flow = null;

    private function flow(): array
    {
        if ($this->flow !== null) {
            return $this->flow;
        }
        $this->flow = (new Paywarr([]))->mediaPipeline();
        // Who asked is personal data: only for those who may open the customers.
        if (!Auth::user()?->hasPermission('admin.users.viewAny')) {
            $this->flow['rows'] = array_map(fn (array $row) => ['person' => null, 'user_name' => ''] + $row, $this->flow['rows']);
        }

        return $this->flow;
    }

    private static function mayChange(): bool
    {
        return (bool) Auth::user()?->hasPermission('admin.servers.update');
    }

    /** A stage from the row of numbers; the same again shows everything. */
    public function showStage(string $stage): void
    {
        $now = $this->tableFilters['stage']['value'] ?? null;
        $this->tableFilters['stage']['value'] = $now === $stage || !isset(self::stages()[$stage]) ? null : $stage;
        $this->flushCachedTableRecords();
        $this->resetPage();
    }

    private static function stages(): array
    {
        return ['person' => 'Needs a person'] + MediaFlow::STAGES;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $search, ?array $filters, int $page, int|string $recordsPerPage) {
                $pick = fn (string $name): string => (string) ($filters[$name]['value'] ?? '');
                $rows = array_filter($this->flow()['rows'], fn (array $row) => ($pick('stage') === '' || $row['stage'] === $pick('stage') || ($pick('stage') === 'person' && MediaFlow::needsPerson($row)))
                    && ($pick('type') === '' || $row['type'] === $pick('type'))
                    && ($pick('source') === '' || (isset($row['seerr']) ? 'seerr:' . $row['seerr'] : 'own') === $pick('source') || isset($row['places'][$pick('source')]) || ($row['provider'] ?? '') === $pick('source'))
                    && ($pick('age') === '' || ($row['asked'] !== null && $row['asked'] < time() - 86400 * (int) $pick('age')))
                    && (trim((string) $search) === '' || mb_stripos($row['title'] . ' ' . ($row['person']['name'] ?? '') . ' ' . ($row['user_name'] ?? ''), trim((string) $search)) !== false));
                $size = $recordsPerPage === 'all' ? max(1, count($rows)) : (int) $recordsPerPage;

                return new LengthAwarePaginator(array_slice($rows, ($page - 1) * $size, $size, true), count($rows), $size, $page);
            })
            ->heading('Requests')
            ->searchable()
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('title')->label('Title')->weight('bold')->wrap()
                    ->description(fn (array $record) => implode(' · ', array_filter([$record['type'] === 'movie' ? 'Movie' : 'Series', $record['seasons'] ? 'Season ' . implode(', ', $record['seasons']) : '', $record['is4k'] ? '4K' : '', $record['source']]))),
                TextColumn::make('stage')->label('Stage')->badge()
                    ->formatStateUsing(fn (string $state, array $record) => MediaFlow::STAGES[$state] . ($state === 'downloading' && $record['percent'] !== null ? ' ' . $record['percent'] . ' %' : ''))
                    ->color(fn (string $state, array $record) => match (true) { $state === 'stopped' => 'danger', MediaFlow::needsPerson($record) => 'warning', in_array($state, ['ready', 'added'], true) => 'success', in_array($state, ['declined', 'removed', 'unknown'], true) => 'gray', default => 'info' }),
                TextColumn::make('problems')->label('What is said')->wrap()->state(fn (array $record) => [...$record['problems'], ...$record['notes']])->listWithLineBreaks()->placeholder('—'),
                TextColumn::make('person')->label('Customer')->state(fn (array $record) => $record['person']['name'] ?? (($record['user_name'] ?? '') !== '' ? $record['user_name'] . ' (not linked)' : null))->placeholder('—')
                    ->url(fn (array $record) => $record['person'] && PaywarrCustomers::canAccess() ? PaywarrCustomers::getUrl(['customer' => $record['person']['id']]) : null)
                    ->visible(fn () => (bool) Auth::user()?->hasPermission('admin.users.viewAny')),
                TextColumn::make('asked')->label('Asked for')->formatStateUsing(fn ($state) => \Carbon\Carbon::createFromTimestamp((int) $state)->diffForHumans())->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('stage')->label('Stage')->options(self::stages()),
                SelectFilter::make('type')->label('Kind')->options(['movie' => 'Movies', 'tv' => 'Series']),
                SelectFilter::make('source')->label('Service')->options(fn () => array_column(array_map(fn ($key, $source) => [$key, $source['name']], array_keys($this->flow()['sources']), $this->flow()['sources']), 1, 0) + ['own' => 'Paywarr\'s own requests']),
                SelectFilter::make('age')->label('Asked for')->options(['1' => 'More than a day ago', '7' => 'More than a week ago', '30' => 'More than 30 days ago']),
            ])
            ->recordActions([
                Action::make('steps')->label('Steps')->icon('ri-route-line')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalHeading(fn (array $record) => $record['title'])->modalWidth('md')
                    ->modalContent(fn (array $record) => new HtmlString('<style>' . RequestSteps::CSS . '.fi-modal .pw-steps{flex-direction:column;gap:.7rem;font-size:.95rem}.fi-modal .pw-steps [data-state=now]::before{border-color:currentColor;background:currentColor}</style>' . RequestSteps::html($record['steps'])))
                    ->schema(fn (array $record): array => array_filter([
                        $record['places'] ? TextEntry::make('where')->label('In')->state(array_column($record['places'], 'name'))->listWithLineBreaks() : null,
                        $record['problems'] || $record['notes'] ? TextEntry::make('said')->label('What is said')->state([...$record['problems'], ...$record['notes']])->listWithLineBreaks() : null,
                    ])),
                $this->decision('approve', 'Approve', 'ri-check-line', 'pending', 'Seerr sends it on to Sonarr or Radarr.')->color('success'),
                $this->decision('decline', 'Decline', 'ri-close-line', 'pending', 'The customer sees that it was declined.')->color('danger'),
                $this->decision('retry', 'Send again', 'ri-refresh-line', 'failed', 'Seerr tries to send it to Sonarr or Radarr once more.'),
                Action::make('search')->label('Search again')->icon('ri-search-line')
                    ->visible(fn (array $record) => self::mayChange() && self::searchable($record) !== [])
                    ->requiresConfirmation()->modalDescription(fn (array $record) => 'Looks for it now in ' . implode(' and ', array_column(self::searchable($record), 'name')) . '.')
                    ->action(function (array $record): void {
                        abort_unless(self::mayChange(), 403);
                        try {
                            foreach (self::searchable($record) as $provider => $place) {
                                (new Paywarr([]))->searchTitleAgain($provider, $record['type'], $place['id'], $record['seasons'], (int) Auth::id());
                            }
                            Notification::make()->title('Searching')->body('What is found shows here within a minute or two.')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title('Not searched')->body($e->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->emptyStateHeading('No requests here')
            ->emptyStateDescription(fn () => $this->flow()['sources'] === [] ? 'Connect Seerr, Sonarr or Radarr to follow requests.' : 'Nothing matches, or nothing has been asked for.');
    }

    /** Servers that have the title, look for it and do not have all of it yet. */
    private static function searchable(array $record): array
    {
        return in_array($record['stage'], ['sent', 'stopped', 'unknown'], true) ? array_filter($record['places'], fn ($place) => $place['looked'] && !$place['complete']) : [];
    }

    private function decision(string $what, string $label, string $icon, string $status, string $says): Action
    {
        return Action::make($what)->label($label)->icon($icon)
            ->visible(fn (array $record) => self::mayChange() && isset($record['seerr']) && $record['status'] === $status)
            ->requiresConfirmation()->modalHeading(fn (array $record) => $label . ': ' . $record['title'])->modalDescription($says)
            ->action(function (array $record) use ($what): void {
                abort_unless(self::mayChange(), 403);
                try {
                    $done = (new Paywarr([]))->decideRequest($record['seerr'], $record['id'], $what, (int) Auth::id());
                    $note = Notification::make()->title($done ? 'Done' : 'Already answered by someone else');
                    ($done ? $note->success() : $note->warning())->send();
                } catch (Throwable $e) {
                    Notification::make()->title('Not changed')->body($e->getMessage())->danger()->send();
                }
                $this->flow = null;
                $this->flushCachedTableRecords();
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->editArrAction('profile', 'Edit quality profile', TextInput::make('value')
                ->label('New minimum custom format score')->integer()->minValue(-100000)->maxValue(100000)),
            $this->editArrAction('format', 'Edit custom format', Select::make('value')
                ->label('Use the format in file names')->options(['yes' => 'Include', 'no' => 'Omit'])),
        ];
    }

    private function editArrAction(string $type, string $label, Select|TextInput $field): Action
    {
        $extension = new Paywarr([]);
        return Action::make('editArr' . ucfirst($type))->label($label)->icon('ri-pencil-line')->color('gray')
            ->visible(fn () => (bool) Auth::user()?->hasPermission('admin.servers.update') && $extension->arrConnectionNames() !== [])
            ->modalDescription('Changes affect future downloads on the selected server. Leave fields blank to keep their current values.')
            ->schema([
                Select::make('provider')->label('Connection')->options(fn () => $extension->arrConnectionNames())->required()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('record', null)),
                Select::make('record')->label($type === 'profile' ? 'Quality profile' : 'Custom format')
                    ->options(fn (Get $get) => $extension->arrConfigurationOptions((string) $get('provider'), $type))
                    ->disabled(fn (Get $get) => !$get('provider'))->required()->searchable(),
                TextInput::make('name')->label('New name')->maxLength(100),
                $field,
            ])
            ->action(function (array $data) use ($extension, $type): void {
                $user = Auth::user();
                abort_unless($user?->hasPermission('admin.servers.update'), 403);
                $changes = [];
                if (($name = trim((string) ($data['name'] ?? ''))) !== '') {
                    $changes['name'] = $name;
                }
                if (($value = $data['value'] ?? null) !== null && $value !== '') {
                    if ($type === 'profile') {
                        $changes['minFormatScore'] = (int) $value;
                    } else {
                        $changes['includeCustomFormatWhenRenaming'] = $value === 'yes';
                    }
                }
                try {
                    $changed = $extension->updateArrConfiguration((string) $data['provider'], $type, (int) $data['record'], $changes, (int) $user->id);
                    Notification::make()->title($changed ? 'Configuration updated' : 'No changes to save')->success()->send();
                } catch (DisplayException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                } catch (Throwable $e) {
                    Notification::make()->title('The configuration could not be saved')
                        ->body('Check the connection and the allowed score range in Sonarr or Radarr.')->danger()->send();
                }
            });
    }

    public function content(Schema $schema): Schema
    {
        $sources = (new Paywarr([]))->arrOperations();
        $sections = [
            Html::make(function (): HtmlString {
                // Read when it is drawn, so the numbers follow an approval.
                $flow = $this->flow();
                $counts = array_count_values(array_column($flow['rows'], 'stage'));

                return new HtmlString(view()->file(__DIR__ . '/../../resources/views/admin/media-flow.blade.php', ['stages' => ['person' => ['Needs a person', count(array_filter($flow['rows'], MediaFlow::needsPerson(...)))]]
                    + array_map(fn ($key) => [MediaFlow::STAGES[$key], $counts[$key] ?? 0], array_combine($way = ['waiting', 'sent', 'downloading', 'adding', 'added', 'ready'], $way)),
                'now' => $this->tableFilters['stage']['value'] ?? null, 'sources' => $flow['sources']])->render());
            }),
            EmbeddedTable::make(),
        ];
        if (!array_filter($sources, fn ($source) => $source['type'] !== 'lidarr')) {
            $sections[] = Section::make('Connect Sonarr or Radarr')
                ->description('With them this page also shows what is downloading, what is added and how much room is left. Add them under Connections.');
        }
        foreach ($sources as $provider => $source) {
            $entries = [];
            $error = implode(' ', $source['errors']);
            if ($error !== '') {
                $entries[] = TextEntry::make($provider . 'Errors')->label('Connection')->state($error);
            }

            $queue = [];
            foreach ($source['queue'] as $i => $item) {
                $queue[] = TextEntry::make($provider . 'Queue' . $i)
                    ->label($item['reason'])->state($item['title'])->helperText($item['detail']);
            }
            if ($queue || !in_array('Download queue unavailable.', $source['errors'], true)) {
                $description = $source['total'] > count($source['records']) ? 'Checked the first ' . count($source['records']) . ' queue records.' : null;
                $entries[] = Section::make('Download problems')->description($description)->compact()->schema($queue ?: [
                    TextEntry::make($provider . 'NoIssues')->hiddenLabel()->state('No queue issues reported.'),
                ]);
            }

            $disks = [];
            foreach ($source['disks'] as $path => $disk) {
                $forecast = match ($disk['days']) {
                    0 => 'Full',
                    null => 'No reliable estimate yet',
                    default => 'About ' . $disk['days'] . ' days until full at the current rate',
                };
                $disks[] = TextEntry::make($provider . 'Disk' . hash('sha256', $path))
                    ->label($disk['label'] !== '' ? $disk['label'] . ' · ' . $path : $path)
                    ->state(self::diskBytes($disk['free']) . ' free of ' . self::diskBytes($disk['total']))->helperText($forecast);
            }
            if ($disks) {
                $entries[] = Section::make('Storage')->description('Capacity estimates use daily disk measurements.')
                    ->compact()->schema($disks);
            }

            $sections[] = Section::make($provider)->schema($entries);
        }

        $say = fn (array $lines): array => array_map(fn (array $line) => __($line[0], $line[1]), $lines);
        foreach ((new Paywarr([]))->mediaTools() as $id => $tool) {
            $at = $tool['at'] ? \Carbon\Carbon::createFromTimestamp($tool['at'])->diffForHumans() : '';
            $lines = [...$say($tool['problems']), ...$say($tool['notes'])];
            $sections[] = Section::make($tool['name'])
                ->description(match ($tool['state']) { 'ready' => null, 'old' => __('Does not answer now. Last read :time.', ['time' => $at]), 'away' => __('Does not answer. Check it under Connections.'), default => __('Not read yet. Open the page again in a minute.') })
                ->schema($lines === [] ? [] : [TextEntry::make('tool' . str_replace(':', '', $id))->label($tool['problems'] ? 'Needs attention' : 'Status')->state($lines)->listWithLineBreaks()]);
        }

        return $schema->components($sections);
    }

    private static function diskBytes(int $bytes): string
    {
        return $bytes >= 1000000000000
            ? number_format($bytes / 1000000000000, 2) . ' TB'
            : number_format($bytes / 1000000000, 2) . ' GB';
    }
}
