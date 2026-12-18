<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio\Admin\Pages;

use App\Classes\FilamentInput;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Designs;

/**
 * System → Theme Studio: a design's own fields as a draft, and publishing it.
 * The same permission as changing Paymenter's Settings.
 *
 * @property-read Schema $form
 * @property-read Schema $toolbar
 */
class ThemeStudio extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-palette-line';

    protected static ?string $title = 'Theme Studio';

    protected static ?string $slug = 'theme-studio';

    #[Locked]
    public string $design = '';

    /** The draft this page shows; null: the published values. */
    #[Locked]
    public ?string $rev = null;

    /** The toolbar: which design to edit. */
    public array $show = [];

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasPermission('admin.settings.update');
    }

    public function mount(): void
    {
        $designs = Designs::all();
        $asked = (string) request()->query('design', '');
        $active = (string) config('settings.theme', 'default');
        $this->design = isset($designs[$asked]) ? $asked : (isset($designs[$active]) ? $active : (string) array_key_first($designs));
        $this->toolbar->fill(['design' => $this->design]);
        $this->load();
    }

    public function getSubheading(): ?string
    {
        $draft = Designs::draft($this->design);

        return ($this->design === config('settings.theme', 'default') ? 'This is the shop\'s design. ' : 'The shop uses another design. ')
            . ($draft ? 'Draft saved ' . date('M j, H:i', $draft['at']) . (($by = User::find($draft['by'])) ? ' by ' . $by->name : '') . '; customers don\'t see it until you publish.'
                : 'These are the published values; customers see a change when you publish.');
    }

    public function toolbar(Schema $schema): Schema
    {
        return $schema->statePath('show')->components([
            Select::make('design')->label('Design')->options(Designs::all())->selectablePlaceholder(false)->live()
                ->helperText('Save your draft before you open another design.')
                ->afterStateUpdated(fn (?string $state) => $this->redirect(static::getUrl(['design' => $state]))),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $sections = [];
        foreach (Designs::fields($this->design) as $field) {
            // A field's own button expects Paymenter's Settings page.
            unset($field['action']);
            $sections[$field['group'] ?? ($field['type'] === 'color' ? 'Colors' : 'Content and options')][] = FilamentInput::convert($field);
        }

        return $schema->statePath('data')->components(array_map(
            fn (string $heading, array $fields) => Section::make($heading)->columns(['lg' => 2])->schema($fields),
            array_keys($sections), $sections,
        ));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('toolbar'), EmbeddedSchema::make('form')]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveDraft')->label('Save draft')->color('gray')->action(function () {
                $rev = Designs::saveDraft($this->design, $this->values(), $this->rev);
                $this->done($rev !== null, 'Draft saved. Customers don\'t see it yet.');
            }),
            Action::make('discardDraft')->label('Discard draft')->color('danger')->link()->requiresConfirmation()
                ->visible(fn () => $this->rev !== null)
                ->action(function () {
                    $this->authorizeChange();
                    $this->done(Designs::discardDraft($this->design, $this->rev), 'Draft discarded. These are the published values.');
                }),
            Action::make('publish')->label('Publish')->requiresConfirmation()
                ->modalDescription('Customers see these values from their next page.')
                ->schema(fn () => $this->design === config('settings.theme', 'default') ? [] : [
                    Checkbox::make('activate')->label('Also make this the shop\'s design'),
                ])
                ->action(function (array $data) {
                    $this->done(Designs::publish($this->design, $this->values(), $this->rev, (bool) ($data['activate'] ?? false)), 'Published');
                }),
        ];
    }

    /** The form's values, after the fields' own rules. */
    private function values(): array
    {
        $this->authorizeChange();

        return Designs::clean($this->design, $this->form->getState());
    }

    private function authorizeChange(): void
    {
        Gate::authorize('has-permission', 'admin.settings.update');
    }

    private function load(): void
    {
        $draft = Designs::draft($this->design);
        $this->rev = $draft['rev'] ?? null;
        $this->form->fill($draft['values'] ?? Designs::published($this->design));
    }

    private function done(bool $ok, string $message): void
    {
        if (!$ok) {
            Notification::make()->title('Not saved: someone else changed this draft')->body('Reload the page to see theirs.')->danger()->persistent()->send();

            return;
        }
        $this->load();
        Notification::make()->title($message)->success()->send();
    }
}
