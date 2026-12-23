<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio\Admin\Pages;

use App\Classes\FilamentInput;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Designs;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Preview;

/**
 * System → Theme Studio: a design's own fields as a draft, beside the page it
 * changes, and publishing it.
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

    /** Page in the preview => its name; the staff member sees their own account there. */
    private const PAGES = ['home' => 'Front page', 'dashboard' => 'Dashboard', 'services' => 'Services', 'invoices' => 'Invoices', 'cart' => 'Cart'];

    /** Width => [name, scale]. */
    private const WIDTHS = [390 => ['Phone', 1], 820 => ['Tablet', .8], 1280 => ['Computer', .6]];

    /** A mark of the values in the preview: the frame loads again when they change. */
    #[Locked]
    public string $previewed = '';

    /** The toolbar: which design to edit, and what the preview shows. */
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
        $this->toolbar->fill(['design' => $this->design, 'page' => 'home', 'width' => 390]);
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
        return $schema->statePath('show')->columns(['md' => 3])->components([
            Select::make('design')->label('Design')->options(Designs::all())->selectablePlaceholder(false)->live()
                ->helperText('Save your draft before you open another design.')
                ->afterStateUpdated(fn (?string $state) => $this->redirect(static::getUrl(['design' => $state]))),
            Select::make('page')->label('Preview')->options(self::PAGES)->selectablePlaceholder(false)->live(),
            Select::make('width')->label('Width')->options(array_map(fn (array $width) => $width[0], self::WIDTHS))->selectablePlaceholder(false)->live(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $sections = [];
        foreach (Designs::fields($this->design) as $field) {
            // A field's own button expects Paymenter's Settings page.
            unset($field['action']);
            $sections[$field['group'] ?? ($field['type'] === 'color' ? 'Colors' : 'Content and options')][] = $input = FilamentInput::convert($field)
                ->live(onBlur: in_array($field['type'], ['text', 'textarea', 'markdown', 'email', 'number'], true));
            if ($input instanceof Select && ($field['multiple'] ?? false)) {
                $input->reorderable();
            }
            if ($input instanceof ColorPicker) {
                // Filament sends a color when its panel is used; this sends a typed one too.
                $input->extraInputAttributes(['x-on:change' => 'setTimeout(() => $wire.$commit())']);
            }
        }

        return $schema->statePath('data')->components(array_map(
            fn (string $heading, array $fields) => Section::make($heading)->schema($fields),
            array_keys($sections), $sections,
        ));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('toolbar'),
            Grid::make(['lg' => 5])->schema([
                EmbeddedSchema::make('form')->columnSpan(['lg' => 2]),
                Html::make(fn () => new HtmlString($this->previewHtml()))->columnSpan(['lg' => 3]),
            ]),
        ]);
    }

    /** Livewire: a field changed. What is not valid yet stays out of the preview. */
    public function updatedData(): void
    {
        try {
            $this->preview($this->values());
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
        }
    }

    private function preview(array $values): void
    {
        $this->previewed = Preview::show($this->design, $values);
    }

    private function previewHtml(): string
    {
        $page = isset(self::PAGES[$this->show['page'] ?? '']) ? $this->show['page'] : 'home';
        $width = isset(self::WIDTHS[(int) ($this->show['width'] ?? 0)]) ? (int) $this->show['width'] : 390;
        $scale = self::WIDTHS[$width][1];
        $unreadable = Designs::unreadable($this->design, $this->data ?? []);

        return ($unreadable ? '<div role="alert" style="margin-bottom:.8rem;padding:.8rem 1rem;border:1px solid #f59e0b;border-radius:10px"><strong>Hard to read. Change these before you publish:</strong><ul style="margin:.4rem 0 0;padding-left:1.2rem;list-style:disc">'
                . implode('', array_map(fn (string $pair) => '<li>' . e($pair) . '</li>', $unreadable)) . '</ul></div>' : '')
            . '<div tabindex="0" style="position:sticky;top:5rem;overflow-x:auto"><div style="width:' . $width * $scale . 'px;height:720px;overflow:hidden;border:1px solid rgba(127,127,127,.35);border-radius:14px">'
            . '<iframe title="Preview" src="' . e(route($page, [Preview::QUERY => $this->previewed])) . '" style="width:' . $width . 'px;max-width:none;height:' . 720 / $scale . 'px;border:0;transform:scale(' . $scale . ');transform-origin:0 0"></iframe></div>'
            . '<p style="margin-top:.5rem;opacity:.75">' . e(__('Only you see this. Links and buttons are off in the preview.')) . '</p></div>';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveDraft')->label('Save draft')->color('gray')->action(function () {
                if (($values = $this->checked('Not saved')) === null) {
                    return;
                }
                $rev = Designs::saveDraft($this->design, $values, $this->rev);
                $this->done($rev !== null, 'Draft saved. Customers don\'t see it yet.');
            }),
            Action::make('discardDraft')->label('Discard draft')->color('danger')->link()->requiresConfirmation()
                ->visible(fn () => $this->rev !== null)
                ->action(function () {
                    $this->authorizeChange();
                    $this->done(Designs::discardDraft($this->design, $this->rev), 'Draft discarded. These are the published values.');
                }),
            Action::make('defaults')->label('Use the defaults')->color('gray')->link()->action(function () {
                $this->authorizeChange();
                $this->fillForm(Designs::defaults($this->design));
                Notification::make()->title('These are the design\'s defaults')->body('Publish to use them, or save them as a draft.')->info()->send();
            }),
            Action::make('publish')->label('Publish')->requiresConfirmation()
                ->modalDescription('Customers see these values from their next page.')
                ->schema(fn () => $this->design === config('settings.theme', 'default') ? [] : [
                    Checkbox::make('activate')->label('Also make this the shop\'s design'),
                ])
                ->action(function (array $data) {
                    if (($values = $this->checked('Not published')) === null) {
                        return;
                    }
                    if ($unreadable = Designs::unreadable($this->design, $values)) {
                        Notification::make()->title('Not published: hard to read')->body(implode('. ', $unreadable) . '.')->danger()->persistent()->send();

                        return;
                    }
                    $this->done(Designs::publish($this->design, $values, $this->rev, (bool) ($data['activate'] ?? false)), 'Published');
                }),
        ];
    }

    /**
     * The form's values, after the fields' own rules. A new picture is stored here, so the preview can show it.
     * shortcut: a picture that is replaced before publishing stays on the disk; remove those if they ever take up room.
     */
    private function values(): array
    {
        $this->authorizeChange();

        return Designs::clean($this->design, $this->form->getState());
    }

    /** The form's values; null after telling which fields are not valid, so a dialog doesn't stay open over them. */
    private function checked(string $refused): ?array
    {
        try {
            return $this->values();
        } catch (ValidationException $e) {
            Notification::make()->title($refused . ': check these fields')->body(e(implode(' ', $e->validator->errors()->all())))->danger()->persistent()->send();

            return null;
        }
    }

    private function authorizeChange(): void
    {
        Gate::authorize('has-permission', 'admin.settings.update');
    }

    private function load(): void
    {
        $draft = Designs::draft($this->design);
        $this->rev = $draft['rev'] ?? null;
        $this->fillForm($draft['values'] ?? Designs::published($this->design));
    }

    private function fillForm(array $values): void
    {
        $this->form->fill($values);
        $this->preview($values);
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
