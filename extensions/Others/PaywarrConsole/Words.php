<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Support\Arr;

/**
 * The console in the reader's language. Its own words come from lang/<language>.json, and the labels and
 * headings of Paymenter's and Paywarr's pages go through the same list. Only for the console: the shop and
 * the classic admin never load it.
 */
final class Words
{
    /** Languages the console is complete in. The others show English, with what Paymenter itself translates. */
    public const LANGUAGES = ['en' => 'English', 'da' => 'Dansk'];

    private const PARTS = '/"[^"]*"|\d+(?:[.,:]\d+)*/';

    /** Filament's own files that are behind in Danish. */
    private const BEHIND = ['filament-forms::components', 'filament-tables::table', 'filament-schemas::components', 'filament-support::components/section',
        'filament-support::components/pagination', 'filament-support::components/required-mark', 'filament-support::components/copyable', 'filament-support::loading',
        'filament-actions::delete', 'filament-actions::restore', 'filament-panels::layout', 'filament-widgets::chart', 'filament-notifications::notification'];

    private const WORDED = [
        \Filament\Forms\Components\TextInput::class, \Filament\Forms\Components\Textarea::class,
        \Filament\Forms\Components\DatePicker::class, \Filament\Forms\Components\DateTimePicker::class,
        \Filament\Forms\Components\Select::class, \Filament\Forms\Components\Radio::class,
        \Filament\Forms\Components\CheckboxList::class, \Filament\Forms\Components\ToggleButtons::class,
        \Filament\Forms\Components\Repeater::class,
        Section::class, \Filament\Tables\Columns\TextColumn::class, \Filament\Infolists\Components\TextEntry::class,
        \Filament\Tables\Table::class, \Filament\Tables\Filters\SelectFilter::class, \Filament\Tables\Filters\TernaryFilter::class, \Filament\Tables\Grouping\Group::class, \Filament\Notifications\Notification::class, Action::class,
    ];

    private static bool $ready = false;

    public static function install(): void
    {
        if (self::$ready) {
            return;
        }
        self::$ready = true;
        if ($language = Prefs::get('language')) {
            app()->setLocale($language);
        }
        $translator = app('translator');
        $translator->addJsonPath(__DIR__ . '/lang');
        $translator->setLoaded([]); // Words read before this request came here.

        if (app()->getLocale() === 'da') {
            // "21 active subscription(s) without an invitation" is in the list as "# active …": numbers and names in quotes as #.
            $translator->handleMissingKeysUsing(function ($key) use ($translator) {
                if (!is_string($key) || !preg_match_all(self::PARTS, $key, $parts)) {
                    return $key;
                }
                $words = $translator->get(preg_replace(self::PARTS, '#', $key));

                return is_string($words) && substr_count($words, '#') === count($parts[0]) && !str_starts_with($words, $key)
                    ? preg_replace_callback('/#/', function () use (&$parts) { return array_shift($parts[0]); }, $words) : $key;
            });
            self::fill($translator);
            // These are built around the English name of the record: "Opret invoice".
            foreach ([['filament-actions', 'create', ['single.label' => 'Opret', 'single.modal.heading' => 'Opret']], ['filament-tables', 'table', ['empty.heading' => 'Intet at vise']]] as [$package, $file, $lines]) {
                $translator->load($package, $file, 'da');
                $translator->addLines(array_combine(array_map(fn ($key) => "$file.$key", array_keys($lines)), $lines), 'da', $package);
            }
            // "24. dec. 2026", not "dec. 24, 2026". A column with a format of its own keeps it.
            \Filament\Tables\Table::configureUsing(fn (\Filament\Tables\Table $table) => $table->defaultDateDisplayFormat('j. M Y')->defaultDateTimeDisplayFormat('j. M Y H:i'));
            \Filament\Schemas\Schema::configureUsing(fn (\Filament\Schemas\Schema $schema) => $schema->defaultDateDisplayFormat('j. M Y')->defaultDateTimeDisplayFormat('j. M Y H:i'));
        }
        // Placeholders, fixed options, descriptions and status words are given to a component after make().
        foreach (self::WORDED as $class) {
            app()->bind($class, __NAMESPACE__ . '\\Worded\\' . class_basename($class));
        }
        \Filament\Tables\Table::configureUsing(fn (\Filament\Tables\Table $table) => $table->emptyStateActions([Columns::first($table)]));
        Action::configureUsing(fn (Action $action) => $action->translateLabel());
        ActionGroup::configureUsing(fn (ActionGroup $group) => $group->translateLabel());
        Column::configureUsing(fn (Column $column) => $column->translateLabel());
        BaseFilter::configureUsing(fn (BaseFilter $filter) => $filter->translateLabel());
        Component::configureUsing(function (Component $component) {
            if (method_exists($component, 'translateLabel') && !$component instanceof Step) {
                $component->translateLabel();
            }
        });
        // Given to make(), so they are there already. A closure is left for its own time.
        Section::configureUsing(fn (Section $section) => (function () { $this->heading = is_string($this->heading) ? __($this->heading) : $this->heading; })->call($section));
        Text::configureUsing(fn (Text $text) => (function () { $this->content = is_string($this->content) ? __($this->content) : $this->content; })->call($text));
    }

    /** What Filament has in English only, from the console's list. */
    private static function fill(\Illuminate\Translation\Translator $translator): void
    {
        foreach (self::BEHIND as $file) {
            [$package, $group] = explode('::', $file);
            $english = $translator->get($file, [], 'en', false);
            $danish = $translator->get($file, [], 'da', false);
            if (!is_array($english)) {
                continue;
            }
            $missing = array_diff_key(Arr::dot($english), is_array($danish) ? Arr::dot($danish) : []);
            $lines = [];
            foreach ($missing as $key => $words) {
                if (is_string($words) && ($said = $translator->get($words)) !== $words && is_string($said)) {
                    $lines["$group.$key"] = $said;
                }
            }
            $translator->addLines($lines, 'da', $package);
        }
    }
}
