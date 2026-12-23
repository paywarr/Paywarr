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

/**
 * The console in the reader's language. Its own words come from lang/<language>.json, and the labels and
 * headings of Paymenter's and Paywarr's pages go through the same list. Only for the console: the shop and
 * the classic admin never load it.
 */
final class Words
{
    /** Languages the console is complete in. The others show English, with what Paymenter itself translates. */
    public const LANGUAGES = ['en' => 'English', 'da' => 'Dansk'];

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
            // These are built around the English name of the record: "Opret invoice".
            foreach ([['filament-actions', 'create', ['single.label' => 'Opret', 'single.modal.heading' => 'Opret']], ['filament-tables', 'table', ['empty.heading' => 'Intet at vise']]] as [$package, $file, $lines]) {
                $translator->load($package, $file, 'da');
                $translator->addLines(array_combine(array_map(fn ($key) => "$file.$key", array_keys($lines)), $lines), 'da', $package);
            }
        }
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
}
