<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons\Admin\Pages;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Paymenter\Extensions\Others\PaywarrSeasons\Admin\EventListPage;
use Paymenter\Extensions\Others\PaywarrSeasons\Events;

/**
 * Paywarr: Mail and offers → Event cards: a card with a title, a few words
 * and a button, shown by itself in its period on the shop's front page, on
 * the customer's dashboard, or both. When periods overlap, the one that
 * started last shows.
 */
class SeasonsEventCards extends EventListPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'ri-megaphone-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Paywarr: Mail and offers';

    protected static ?int $navigationSort = 1291;

    protected static ?string $navigationLabel = 'Event cards';

    protected static ?string $title = 'Event cards';

    protected static ?string $slug = 'paywarr-seasons-event-cards';

    protected static function kind(): string
    {
        return 'card';
    }

    protected static function noun(): string
    {
        return 'event card';
    }

    public function getSubheading(): ?string
    {
        return app()->getLocale() === 'da'
            ? 'Vælg, hvor kortet skal vises. Hvis perioder overlapper, vises kun det aktive kort med den seneste startdato.'
            : 'Choose where the card appears. If schedules overlap, only the active card with the latest start time appears.';
    }

    private function destinations(): array
    {
        return app()->getLocale() === 'da'
            ? ['shop' => 'Butikkens forside', 'dashboard' => 'Kundens oversigt', 'both' => 'Begge']
            : Events::WHERE;
    }

    protected function blank(): array
    {
        return ['where' => 'both', 'button' => 'Read more'];
    }

    protected function fields(?array $record): array
    {
        return [
            TextInput::make('title')->label('Title')->required()->maxLength(80)->placeholder('Halloween on the server'),
            Textarea::make('text')->label('Text')->rows(3)->maxLength(400)->placeholder('Scary films all week, and a movie night on Friday.'),
            TextInput::make('emoji')->label('Emoji (optional)')->maxLength(8)->placeholder('🎃'),
            TextInput::make('button')->label('Text on the button')->maxLength(40),
            TextInput::make('link')->label('Button link (optional)')->maxLength(500)
                ->placeholder('https://discord.gg/… or /stats/wrapped')
                ->helperText('An address (https://…, opens in a new tab) or a page in the shop starting with /. Without a link: no button.')
                ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                    if (trim((string) $value) !== '' && Events::link((string) $value) === '') {
                        $fail('Use https://… or a path starting with /.');
                    }
                }),
            Select::make('where')->label('Where it shows')->options($this->destinations())->required(),
        ];
    }

    protected function columns(): array
    {
        return [
            TextColumn::make('title')->label(app()->getLocale() === 'da' ? 'Kort' : 'Card')->wrap()->description(fn (array $record) => mb_strimwidth((string) ($record['text'] ?? ''), 0, 90, '…'))
                ->prefix(fn (array $record) => ($record['emoji'] ?? '') !== '' ? $record['emoji'] . ' ' : ''),
            TextColumn::make('where')->label(app()->getLocale() === 'da' ? 'Vises på' : 'Where')->wrap()->formatStateUsing(fn ($state) => $this->destinations()[$state] ?? $state),
            TextColumn::make('link')->label(app()->getLocale() === 'da' ? 'Knap' : 'Button')->state(fn (array $record) => ($record['link'] ?? '') !== '' ? ($record['button'] ?: 'Read more') . ' → ' . $record['link'] : (app()->getLocale() === 'da' ? 'Ingen knap' : 'No button'))->wrap(),
        ];
    }
}
