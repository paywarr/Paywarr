<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons\Admin;

use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\PaywarrSeasons\Events;
use Paymenter\Extensions\Others\PaywarrSeasons\EventStore;

/**
 * An admin page with a list of things that run in a period (event cards,
 * planned effects, votes): New, Edit, Copy and Delete, and whether each is
 * planned, running or over. The pages say what the thing is (kind, fields,
 * columns) and add their own extras.
 */
abstract class EventListPage extends Page implements HasTable
{
    use InPaywarrMenu;
    use InteractsWithTable;

    /** 'card', 'effect' or 'vote'. */
    abstract protected static function kind(): string;

    /** "event card", for buttons and notices. */
    abstract protected static function noun(): string;

    /** The form's fields, without Starts and Ends. $record: the item edited (null: new). */
    abstract protected function fields(?array $record): array;

    /** The columns before When and State. */
    abstract protected function columns(): array;

    /** A new item's form, before Starts and Ends. */
    protected function blank(): array
    {
        return [];
    }

    /** Whether an item's form may be changed (a vote with votes keeps its answers). */
    protected function changeable(array $record): bool
    {
        return true;
    }

    /** Extras above the list. */
    protected function above(): array
    {
        return [];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([...$this->above(), EmbeddedTable::make()]);
    }

    /** The form with Starts and Ends, in the shop's time zone. */
    private function fieldsAndTimes(?array $record): array
    {
        return [
            ...$this->fields($record),
            DateTimePicker::make('starts')->label('Starts')->seconds(false)->required()->helperText('In the shop\'s time zone. It starts and ends by itself.'),
            DateTimePicker::make('ends')->label('Ends')->seconds(false)->required()->after('starts'),
        ];
    }

    private function save(array $data, ?string $id): void
    {
        $item = Events::clean(static::kind(), $data, $id);
        if ($item === null) {
            Notification::make()->title('Not saved: fill in the fields marked, and an end after the start')->danger()->send();

            return;
        }
        EventStore::put(static::kind(), $item);
        $state = Events::state($item, time());
        Notification::make()->title(match ($state) {
            'running' => 'Saved: showing now, until ' . Events::local((int) $item['ends'], 'M j, H:i'),
            'planned' => 'Saved: starts ' . Events::local((int) $item['starts'], 'M j, H:i'),
            default => 'Saved, but its time is over',
        })->success()->send();
        $this->resetTable();
    }

    protected function getHeaderActions(): array
    {
        return [$this->newAction()];
    }

    /** New, filled with what the caller already knows (an effect, a date). */
    public function newAction(): Action
    {
        $now = time();

        return Action::make('new')->label('New ' . static::noun())->icon('ri-add-line')
            ->visible(fn () => self::canEdit())
            ->fillForm(fn (array $arguments) => array_intersect_key($arguments, $this->blank()) + $this->blank() + ['starts' => Events::local($now), 'ends' => Events::local($now + 7 * 86400)])
            ->schema(fn () => $this->fieldsAndTimes(null))
            ->modalSubmitActionLabel('Save')
            ->action(function (array $data) {
                abort_unless(self::canEdit(), 403);
                $this->save($data, null);
            });
    }

    public function table(Table $table): Table
    {
        $now = time();
        $da = app()->getLocale() === 'da';
        $items = EventStore::all(static::kind());
        $counts = Events::scheduleCounts($items, $now);

        return $table
            ->heading(sprintf($da ? '%d aktive · %d planlagte · %d afsluttede' : '%d running · %d planned · %d ended', $counts['running'], $counts['planned'], $counts['over']))
            ->description(($da ? 'Tidsplan · ' : 'Schedule · ') . Events::local($now, 'e') . ' · ' . Events::local($now))
            ->records(function () use ($items, $now) {
                $rows = [];
                foreach (array_reverse($items) as $item) {
                    $rows[$item['id']] = $item + ['state' => Events::state($item, $now)];
                }

                return $rows;
            })
            ->paginated(false)
            ->emptyStateHeading('Nothing yet')
            ->emptyStateDescription('"New ' . static::noun() . '" at the top makes one.')
            ->columns([
                ...$this->columns(),
                TextColumn::make('starts')->label($da ? 'Periode' : 'When')->wrap()
                    ->formatStateUsing(fn ($state, array $record) => Events::local((int) $state, 'M j, Y H:i') . ' – ' . Events::local((int) $record['ends'], 'M j, Y H:i')),
                TextColumn::make('state')->label($da ? 'Status' : 'State')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) { 'running' => $da ? 'Aktiv' : 'Running', 'planned' => $da ? 'Planlagt' : 'Planned', default => $da ? 'Afsluttet' : 'Over' })
                    ->color(fn (string $state) => match ($state) { 'running' => 'success', 'planned' => 'info', default => 'gray' }),
            ])
            ->recordActions([
                Action::make('edit')->label('Edit')->icon('ri-pencil-line')
                    ->visible(fn () => self::canEdit())
                    ->fillForm(fn (array $record) => $this->formData($record))
                    ->schema(fn (array $record) => $this->fieldsAndTimes($record))
                    ->modalSubmitActionLabel('Save')
                    ->action(function (array $data, array $record) {
                        abort_unless(self::canEdit(), 403);
                        $this->save($this->changeable($record) ? $data : $this->keep($record, $data), $record['id']);
                    }),
                Action::make('copy')->label('Copy')->icon('ri-file-copy-line')->color('gray')
                    ->visible(fn () => self::canEdit())
                    ->fillForm(fn (array $record) => ['starts' => Events::nextYear((int) $record['starts']), 'ends' => Events::nextYear((int) $record['ends'])])
                    ->schema([
                        DateTimePicker::make('starts')->label('Starts')->seconds(false)->required()->helperText('A copy with the same contents, for another time (next year by default).'),
                        DateTimePicker::make('ends')->label('Ends')->seconds(false)->required()->after('starts'),
                    ])
                    ->modalSubmitActionLabel('Copy')
                    ->action(function (array $data, array $record) {
                        abort_unless(self::canEdit(), 403);
                        $this->save(['starts' => $data['starts'], 'ends' => $data['ends']] + $this->formData($record), null);
                    }),
                Action::make('delete')->label('Delete')->icon('ri-delete-bin-line')->color('danger')
                    ->visible(fn () => self::canEdit())
                    ->requiresConfirmation()
                    ->modalDescription(static::kind() === 'vote' ? 'The vote and every answer given are deleted.' : 'It is gone from the shop at once.')
                    ->action(function (array $record) {
                        abort_unless(self::canEdit(), 403);
                        EventStore::delete(static::kind(), (string) $record['id']);
                        Notification::make()->title('Deleted')->success()->send();
                        $this->resetTable();
                    }),
            ]);
    }

    /** A stored item as the form has it. */
    protected function formData(array $record): array
    {
        return ['starts' => Events::local((int) $record['starts']), 'ends' => Events::local((int) $record['ends'])]
            + array_diff_key($record, array_flip(['id', 'starts', 'ends', 'state']));
    }

    /** The form's data for an item that may not change its contents: only the times. */
    protected function keep(array $record, array $data): array
    {
        return ['starts' => $data['starts'], 'ends' => $data['ends']] + $this->formData($record);
    }
}
