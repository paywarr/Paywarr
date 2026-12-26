<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio\Admin\Pages;

use App\Classes\FilamentInput;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Designs;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Preview;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Sections;
use Paywarr\Studio\Layout;

/**
 * System → Theme Studio: a design's own fields as a draft, on and beside the
 * page they change, and publishing it. The page is the whole window: the bar,
 * the fields and the preview are in studio.blade.php.
 * The same permission as changing Paymenter's Settings.
 *
 * @property-read Schema $form
 */
class ThemeStudio extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-palette-line';

    protected static ?string $title = 'Theme Studio';

    protected static ?string $slug = 'theme-studio';

    protected string $view = 'paywarr-theme-studio::studio';

    /** Page a field names with "page" => its name. */
    private const PAGES = ['home' => 'Front page', 'dashboard' => 'Dashboard', 'shop' => 'Shop', 'services' => 'Services', 'invoices' => 'Invoices', 'checkout' => 'Checkout', 'stats' => 'My stats'];

    /** The groups most designs have, in the order a design is made; a design's other groups follow. */
    private const GROUPS = [
        'Colors' => 'ri-contrast-drop-2-line', 'Text' => 'ri-font-size-2', 'Buttons' => 'ri-cursor-line', 'Cards' => 'ri-layout-grid-line', 'Background' => 'ri-image-2-line',
        'Movement' => 'ri-speed-up-line', 'Layout' => 'ri-layout-masonry-line', 'Menu' => 'ri-menu-2-line', 'Logo' => 'ri-shield-star-line', 'Pictures' => 'ri-gallery-line',
    ];

    /** Fields that are typed in: the preview follows at each pause. */
    private const TYPED = ['text', 'textarea', 'markdown', 'email', 'number'];

    /** Steps that can be undone. */
    private const STEPS = 60;

    #[Locked]
    public string $design = '';

    /** Snapshot guard, including when there is no draft. */
    #[Locked]
    public ?string $rev = null;

    #[Locked]
    public bool $hasDraft = false;

    /** Marks of the values in the preview, as they were when the page opened or was last saved, and as published. */
    #[Locked]
    public string $previewed = '';

    #[Locked]
    public string $saved = '';

    #[Locked]
    public string $published = '';

    /** Every step's mark, and the one shown now: undo and redo walk along them. */
    #[Locked]
    public array $steps = [];

    #[Locked]
    public int $at = 0;

    /** The field being typed in: its pauses are one step together. */
    #[Locked]
    public ?string $typing = null;

    /** Fields that are not as published. */
    #[Locked]
    public array $changed = [];

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasPermission('admin.settings.update');
    }

    #[Locked]
    public bool $storyline = false;

    public static function allowsStudio(string $action): bool
    {
        return self::canAccess() && in_array($action, ['edit', 'preview', 'publish', 'restore', 'import'], true)
            && (bool) Auth::user()?->hasPermission("admin.studio.$action");
    }

    private function authorizeStudio(): void
    {
        abort_unless($this->storyline && self::allowsStudio('edit') && self::allowsStudio('preview'), 403);
    }

    public function getView(): string
    {
        return $this->storyline ? 'paywarr-theme-studio::storyline' : parent::getView();
    }

    #[Locked]
    public string $openedCopy = '';

    #[Locked]
    public array $copyRevisions = [];

    /** Keep native fields on the server. Expose only the preview palette. */
    private static function palette(array $values): array
    {
        return array_intersect_key($values, array_flip([
            'night-primary', 'night-base', 'night-background', 'night-background-secondary', 'night-muted', 'night-neutral',
        ]));
    }

    private function sourceOverrides(array $state): array
    {
        if ($this->openedCopy !== '') {
            return Designs::copyDraft($this->openedCopy)['overrides'] ?? [];
        }
        $defaults = Designs::defaults($this->design);

        return array_filter($state['draft']['values'] ?? $state['published'],
            fn ($value, $key) => $value !== ($defaults[$key] ?? null), ARRAY_FILTER_USE_BOTH);
    }

    public function openWorkspace(): array
    {
        $this->authorizeStudio();
        $state = Designs::snapshot($this->design);
        $this->rev = $state['revision'];

        $document = $state['layout'];
        if ($this->openedCopy !== '') {
            $copy = Designs::copyDraft($this->openedCopy);
            abort_unless($copy !== null, 404);
            $this->copyRevisions[$this->openedCopy] = $copy['rev'];
            $document = $copy['document'] + ['child' => ['id' => $this->openedCopy, 'name' => $copy['name']]];
        }
        $parents = $palettes = [];
        $overrides = $this->sourceOverrides($state);
        foreach (Designs::all() as $key => $name) {
            if (Designs::supportsLayout($key)) {
                $parents[$key] = $name;
                $palettes[$key] = self::palette(Designs::clean($key, $overrides + Designs::published($key)));
            }
        }

        return [
            'colors' => self::palette($state['draft']['values'] ?? $state['published']),
            'parents' => $parents, 'palettes' => $palettes, 'copies' => Designs::copies(),
            'document' => $document, 'live' => $state['live'],
            'componentStyles' => file_get_contents(base_path('themes/paywarr/data/studio/components.css')),
            'tokens' => Layout::TOKENS, 'widgets' => Layout::widgets(), 'pages' => Layout::pages(),
            'canPublish' => self::allowsStudio('publish'),
            'design' => $this->design, 'user' => Auth::id(),
        ];
    }

    #[\Livewire\Attributes\Renderless]
    public function studioPreview(array $document, string $page, string $stage): array
    {
        $this->authorizeStudio();

        $parent = $document['parent'] ?? null;
        abort_unless(is_string($parent) && Designs::supportsLayout($parent), 403);

        return Preview::fragments($parent, $document, $page, $stage);
    }

    public function writeWorkspace(array $document, bool $publish = false, string $note = ''): array
    {
        $this->authorizeStudio();
        abort_if($publish && !self::allowsStudio('publish'), 403);
        $state = Designs::snapshot($this->design);
        if (array_key_exists('child', $document)) {
            $child = $document['child'];
            unset($document['child']);
            abort_if($publish, 403);
            if (!is_array($child) || !is_string($child['id'] ?? null) || !is_string($child['name'] ?? null)
                || count($child) !== 2) {
                return ['error' => __('Invalid theme copy')];
            }
            $id = $child['id'];
            try {
                $rev = Designs::saveCopy($id, $child['name'], $document, $this->copyRevisions[$id] ?? null, $this->sourceOverrides($state));
            } catch (\InvalidArgumentException $invalid) {
                return ['error' => __($invalid->getMessage())];
            }
            if ($rev === null) {
                return ['conflict' => true];
            }
            $this->copyRevisions[$id] = $rev;

            return ['saved' => true];
        }
        abort_if($this->openedCopy !== '', 403);
        if ($state['revision'] !== $this->rev) {
            return ['conflict' => true];
        }
        $values = $state['draft']['values'] ?? $state['published'];
        if ($publish && Designs::unreadable($this->design, $values)) {
            return ['error' => __('Resolve contrast problems in Theme Studio before publishing.')];
        }
        try {
            if (!$publish) {
                $rev = Designs::saveDraft($this->design, $values, $this->rev, $document);
            } else {
                if (!Designs::publish($this->design, $values, $this->rev, false, $note, $document)) {
                    return ['conflict' => true];
                }
                $latest = Designs::snapshot($this->design);
                if ($latest['draft'] !== null || $latest['live'] !== $document) {
                    return ['conflict' => true];
                }
                $rev = $latest['revision'];
            }
        } catch (\InvalidArgumentException $invalid) {
            return ['error' => __($invalid->getMessage())];
        }
        if ($rev === null) {
            return ['conflict' => true];
        }
        $this->rev = $rev;

        return ['saved' => true];
    }

    public function mount(): void
    {
        $designs = Designs::all();
        $asked = (string) request()->query('design', '');
        $active = (string) config('settings.theme', 'default');
        $this->design = isset($designs[$asked]) ? $asked : (isset($designs[$active]) ? $active : (string) array_key_first($designs));
        $this->storyline = request()->query('studio') === 'storyline' && Designs::supportsLayout($this->design);
        if ($this->storyline) {
            $this->authorizeStudio();
            $id = request()->query('copy');
            if ($id !== null) {
                abort_unless(is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id), 404);
                $copy = Designs::copyDraft($id);
                abort_unless($copy !== null, 404);
                $this->openedCopy = $id;
                $this->design = $copy['parent'];
            }

            return;
        }
        $this->load();
    }

    public function form(Schema $schema): Schema
    {
        $sections = [];
        $defaults = Designs::defaults($this->design);
        foreach (Designs::fields($this->design) as $name => $field) {
            // A field's own button expects Paymenter's Settings page.
            unset($field['action'], $field['hint']);
            $input = ($field['sections'] ?? false) && is_array($field['options'] ?? null) ? Sections::from($field) : FilamentInput::convert($field)
                ->live(debounce: in_array($field['type'], self::TYPED, true) ? '400ms' : null);
            if ($input instanceof ColorPicker) {
                // Filament sends a color when its panel is used; this sends a typed one too.
                $input->extraInputAttributes(['x-on:change' => 'setTimeout(() => $wire.$commit())']);
            }
            $sections[self::group($field)][] = $input
                ->extraFieldWrapperAttributes(['data-field' => $name, 'x-show' => 'shown(' . Js::from($name) . ')'])
                ->hint(fn () => ($this->data[$name] ?? null) != $defaults[$name] && !(blank($this->data[$name] ?? null) && blank($defaults[$name]))
                    ? new HtmlString('<button type="button" class="ts-back" wire:click="back(' . e(Js::from([$name])) . ')">' . e(__('Reset')) . '</button>') : null);
        }

        return $schema->statePath('data')->components(array_map(
            fn (string $group, array $fields) => Section::make($group)->schema($fields)->extraAttributes(['x-show' => 'has(' . Js::from($group) . ')', 'class' => 'ts-group']),
            array_keys($sections), $sections,
        ));
    }

    /** The heading a field stands under: its page's, or its own group. */
    private static function group(array $field): string
    {
        return self::PAGES[$field['page'] ?? ''] ?? $field['group'] ?? ($field['type'] === 'color' ? 'Colors' : 'Content and options');
    }

    protected function getViewData(): array
    {
        if ($this->storyline) {
            $this->authorizeStudio();

            return ['designs' => array_filter(Designs::all(), [Designs::class, 'supportsLayout'], ARRAY_FILTER_USE_KEY)];
        }
        $fields = $groups = [];
        foreach (Designs::fields($this->design) as $name => $field) {
            $group = self::group($field);
            $fields[$name] = ['label' => __($field['label'] ?? $name), 'group' => $group, 'page' => isset(self::PAGES[$field['page'] ?? '']) ? $field['page'] : null,
                'parts' => isset($field['part']) ? array_values((array) $field['part']) : (isset($field['selector']) ? [$name] : []), 'sections' => (bool) ($field['sections'] ?? false)];
            $groups[$group] ??= ['label' => __($group), 'icon' => self::GROUPS[$group] ?? 'ri-equalizer-line', 'page' => $fields[$name]['page']];
        }
        $order = array_flip([...array_values(self::PAGES), ...array_keys(self::GROUPS)]);
        uksort($groups, fn (string $a, string $b) => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));
        $draft = Designs::draft($this->design);
        $staff = fn (?int $id) => $id ? User::find($id)?->name : null;

        return [
            'designs' => Designs::all(),
            'active' => $this->design === config('settings.theme', 'default'),
            'groups' => $groups,
            'pages' => $pages = $this->pages(),
            'unreadable' => Designs::unreadable($this->design, $this->data ?? []),
            'draft' => $draft ? ['at' => $draft['at'], 'by' => $staff($draft['by'])] : null,
            'versions' => array_map(fn (array $version) => ['at' => $version['at'], 'by' => $staff($version['by'] ?? null), 'note' => $version['note']], Designs::versions($this->design)),
            'changes' => array_map(fn (string $name) => $fields[$name]['label'], array_combine($this->changed, $this->changed)),
            'setup' => [
                'design' => $this->design, 'query' => Preview::QUERY, 'fields' => $fields,
                'pages' => array_map(fn (array $page) => $page['url'], $pages), 'groups' => array_map(fn (array $group) => $group['label'], $groups),
                'parts' => array_map(fn (string $selector, string $part) => ['part' => $part, 'selector' => $selector, 'label' => $fields[$part]['label'] ?? __(Str::ucfirst($part))], $parts = Designs::parts($this->design), array_keys($parts)),
            ],
        ];
    }

    /** What the preview can show: the staff member's own account, and the shop's first products. @return array<string, array{name: string, url: string}> */
    private function pages(): array
    {
        $product = Product::where('hidden', false)->whereHas('category')->with('category')->orderBy('sort')->first();
        $urls = ['home' => route('home'), 'dashboard' => route('dashboard'), 'services' => route('services'), 'invoices' => route('invoices'), 'checkout' => route('cart')];
        if (\Illuminate\Support\Facades\Route::has('extensions.paywarr-stats')) {
            $urls['stats'] = route('extensions.paywarr-stats');
        }
        if ($product) {
            /** @var \App\Models\Category $category */
            $category = $product->category;
            $urls['shop'] = route('category.show', ['category' => $category->slug]);
        }
        // Only a product with something to choose: Paymenter puts any other in the cart as soon as its checkout is opened.
        $choice = Product::where('hidden', false)->where(fn ($query) => $query->whereNull('stock')->orWhere('stock', '>', 0))->whereHas('category')
            ->where(fn ($query) => $query->has('plans', '>', 1)->orWhereHas('configOptions'))->with('category')->orderBy('sort')->first();
        if ($choice) {
            /** @var \App\Models\Category $category */
            $category = $choice->category;
            $urls['checkout'] = route('products.checkout', ['category' => $category->slug, 'product' => $choice->slug]);
        }
        $pages = [];
        foreach (self::PAGES as $page => $name) {
            if (isset($urls[$page])) {
                $pages[$page] = ['name' => __($name), 'url' => $urls[$page]];
            }
        }

        return $pages;
    }

    /** Livewire: a field changed. What is not valid yet stays out of the preview. */
    public function updatedData(mixed $value, ?string $name = null): void
    {
        try {
            $values = $this->values();
            $typed = in_array(Designs::fields($this->design)[$name]['type'] ?? null, self::TYPED, true) ? $name : null;
            $this->step($values, $typed !== null && $typed === $this->typing);
            $this->typing = $typed;
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
        }
    }

    /** The preview shows these values, and undo comes back to the ones before; $more: still the same step. */
    private function step(array $values, bool $more = false): void
    {
        $this->show($values);
        $this->typing = null;
        if (($this->steps[$this->at] ?? null) !== $this->previewed) {
            $this->steps = array_slice([...array_slice($this->steps, 0, $this->at + ($more ? 0 : 1)), $this->previewed], -self::STEPS);
            $this->at = count($this->steps) - 1;
        }
    }

    private function show(array $values): void
    {
        $this->previewed = Preview::show($this->design, $values);
        $published = Designs::published($this->design);
        $this->changed = array_keys(array_filter(Designs::clean($this->design, $values), fn ($value, $name) => $value !== $published[$name], ARRAY_FILTER_USE_BOTH));
    }

    public function undo(int $by = -1): void
    {
        $this->authorizeChange();
        $to = $this->at + ($by < 0 ? -1 : 1);
        if (isset($this->steps[$to]) && ($values = Preview::values($this->design, $this->steps[$to])) !== null) {
            $this->at = $to;
            $this->typing = null;
            $this->form->fill($values);
            $this->show($values);
        }
    }

    /** These fields as the design has them. */
    public function back(array $names): void
    {
        $this->change(array_intersect_key(Designs::defaults($this->design), array_flip(array_filter($names, 'is_string'))));
    }

    /** The parts of a page that are shown, in their order. */
    public function arrange(string $name, array $shown): void
    {
        $field = Designs::fields($this->design)[$name] ?? [];
        abort_unless((bool) ($field['sections'] ?? false), 404);
        $all = array_map('strval', array_keys($field['options']));
        $shown = array_values(array_unique(array_intersect($shown, $all)));
        if (!$shown) {
            Notification::make()->title(__('At least one part stays'))->warning()->send();

            return;
        }
        $values = [$name => $shown === $all ? [] : $shown];
        foreach ($field['needs'] ?? [] as $other => $value) {
            // Such as a layout: with the design's own, the order would change nothing.
            if (($this->data[$other] ?? 'design') === 'design') {
                $values[$other] = $value;
            }
        }
        $this->change($values);
    }

    /** @param array<int, string> $parts @return array<int, string> */
    public static function moved(array $parts, int $at, int $by): array
    {
        if (isset($parts[$at + $by])) {
            [$parts[$at], $parts[$at + $by]] = [$parts[$at + $by], $parts[$at]];
        }

        return $parts;
    }

    public function useVersion(string $number): void
    {
        $this->authorizeChange();
        if ($values = Designs::version($this->design, $number)) {
            $this->fillForm($values);
            Notification::make()->title(__('This is the earlier version'))->body(__('Publish to use it, or save it as a draft.'))->info()->send();
        }
    }

    /** Some values beside the ones in the form; pictures stay as they are. */
    private function change(array $values): void
    {
        $this->authorizeChange();
        $this->fillForm($values + (Preview::values($this->design, $this->previewed) ?? Designs::published($this->design)));
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('export')->label('Export')->icon('ri-download-2-line')->action(function () {
                    if (($values = $this->checked('Not exported')) !== null) {
                        return response()->streamDownload(fn () => print (Designs::export($this->design, $values)), "theme-{$this->design}-" . date('Y-m-d') . '.json', ['Content-Type' => 'application/json']);
                    }
                }),
                Action::make('import')->label('Import')->icon('ri-upload-2-line')
                    ->modalDescription('The values are put in the form. Nothing changes in the shop until you publish. Pictures are not in the file.')
                    ->schema([FileUpload::make('file')->label('File from "Export"')->acceptedFileTypes(['application/json', 'text/plain'])->maxSize(256)->storeFiles(false)->required()])
                    ->action(function (array $data) {
                        $this->authorizeChange();
                        $file = is_array($data['file']) ? reset($data['file']) : $data['file'];
                        $values = Designs::import($this->design, (string) $file?->get());
                        if (!$values) {
                            Notification::make()->title('Not imported')->body('This is not a file from Theme Studio\'s Export, or nothing in it fits this design.')->danger()->send();

                            return;
                        }
                        $this->change($values);
                        Notification::make()->title('Imported')->body('Publish to use the values, or save them as a draft.')->success()->send();
                    }),
                Action::make('defaults')->label('Reset the whole design')->icon('ri-restart-line')->action(function () {
                    $this->authorizeChange();
                    $this->fillForm(Designs::defaults($this->design));
                    Notification::make()->title('These are the design\'s defaults')->body('Publish to use them, or save them as a draft.')->info()->send();
                }),
                Action::make('discardDraft')->label('Discard draft')->icon('ri-delete-bin-line')->color('danger')->requiresConfirmation()
                    ->modalDescription('The draft is removed, and the form shows the published values. Customers see no change.')
                    ->visible(fn () => $this->hasDraft)
                    ->action(function () {
                        $this->authorizeChange();
                        $this->done(Designs::discardDraft($this->design, $this->rev), 'Draft discarded. These are the published values.');
                    }),
            ])->label('More')->icon('ri-more-2-line')->color('gray')->iconButton(),
            Action::make('saveDraft')->label('Save draft')->color('gray')->action(function () {
                if (($values = $this->checked('Not saved')) === null) {
                    return;
                }
                $this->done(Designs::saveDraft($this->design, $values, $this->rev) !== null, 'Draft saved. Customers don\'t see it yet.');
            }),
            Action::make('publish')->label('Publish')->requiresConfirmation()
                ->modalDescription('Customers see these values from their next page.')
                ->schema(fn () => [
                    TextInput::make('note')->label('What is new (for the history)')->maxLength(120),
                    ...($this->design === config('settings.theme', 'default') ? [] : [Checkbox::make('activate')->label('Also make this the shop\'s design')]),
                ])
                ->action(function (array $data) {
                    if (($values = $this->checked('Not published')) === null) {
                        return;
                    }
                    if ($unreadable = Designs::unreadable($this->design, $values)) {
                        Notification::make()->title('Not published: hard to read')->body(implode('. ', $unreadable) . '.')->danger()->persistent()->send();

                        return;
                    }
                    $this->done(Designs::publish($this->design, $values, $this->rev, (bool) ($data['activate'] ?? false), (string) ($data['note'] ?? '')), 'Published');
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
        if (!empty(Designs::draft($this->design)['layout'])) {
            abort_unless(self::allowsStudio('edit'), 403);
        }
    }

    private function load(): void
    {
        $snapshot = Designs::snapshot($this->design);
        $this->rev = $snapshot['revision'];
        $this->hasDraft = $snapshot['draft'] !== null;
        $this->published = Preview::show($this->design, $snapshot['published']);
        $this->fillForm($snapshot['draft']['values'] ?? $snapshot['published']);
        $this->saved = $this->previewed;
    }

    private function fillForm(array $values): void
    {
        $values = Designs::clean($this->design, $values);
        $this->form->fill($values);
        $this->step($values);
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
