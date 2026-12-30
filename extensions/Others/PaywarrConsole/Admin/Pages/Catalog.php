<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Resources\CategoryResource;
use App\Admin\Resources\ConfigOptionResource;
use App\Admin\Resources\ProductResource;
use App\Exceptions\DisplayException;
use App\Models\Category;
use App\Models\ConfigOption;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\PaywarrConsole\Figures;
use Paymenter\Extensions\Others\PaywarrConsole\Guided\CategorySteps;
use Paymenter\Extensions\Others\PaywarrConsole\Guided\CreateConfigOption;
use Paymenter\Extensions\Others\PaywarrConsole\Guided\CreateProduct;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;
use Paymenter\Extensions\Others\PaywarrConsole\OptionSets;
use Paymenter\Extensions\Others\PaywarrConsole\Shelves;
use Paymenter\Extensions\Servers\Paywarr\Admin\OptionVariables;

/** The whole shop on one page: categories, the products in them, and the options they share. */
class Catalog extends Page
{
    use CategorySteps, InConsole;

    protected static ?string $slug = 'catalog';

    protected static ?string $title = 'Catalog Studio';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-stack-line';

    protected string $view = 'paywarr-console::catalog';

    #[Url(except: 'shop')]
    public string $show = 'shop';

    /** The category in the preview; none is the shop's front page. */
    #[Url(as: 'category', except: null)]
    public ?int $open = null;

    /** Goes up when the page has to be drawn again as it is saved, not as it was dragged. */
    public int $turn = 0;

    public static function canAccess(): bool
    {
        return CategoryResource::canViewAny() || ProductResource::canViewAny() || ConfigOptionResource::canViewAny();
    }

    public function look(?int $category): void
    {
        $this->open = $category;
        // On a small screen the preview is below the shelves.
        $this->js("innerWidth < 1280 && document.querySelector('.c-window')?.scrollIntoView()");
    }

    /** Dropped with the mouse or a finger. */
    public function put(string $kind, int $id, ?int $into, array $order): void
    {
        try {
            $kind === 'category' ? Shelves::moveCategory(Category::findOrFail($id), $into, $order) : Shelves::moveProduct(Product::findOrFail($id), (int) $into, $order);
        } catch (DisplayException $e) {
            $this->turn++;
            Notification::make()->danger()->title(__($e->getMessage()))->send();
        }
    }

    /** One place up or down, for the keyboard. */
    public function nudge(string $kind, int $id, int $by): void
    {
        $record = $kind === 'category' ? Category::findOrFail($id) : Product::findOrFail($id);
        $into = $kind === 'category' ? $record->parent_id : $record->category_id;
        $order = $record->newQuery()->where($kind === 'category' ? 'parent_id' : 'category_id', $into)->orderBy('sort')->orderBy('id')->pluck('id')->all();
        $at = array_search($id, $order, true);
        $to = max(0, min(count($order) - 1, $at + ($by <=> 0)));
        [$order[$at], $order[$to]] = [$order[$to], $order[$at]];
        $this->put($kind, $id, $into, $order);
    }

    public function flip(int $product): void
    {
        $product = Product::findOrFail($product);
        abort_unless(ProductResource::canEdit($product), 403);
        $product->update(['hidden' => !$product->hidden]);
    }

    public function removeCategory(int $category): void
    {
        $category = Category::findOrFail($category);
        abort_unless(CategoryResource::canDelete($category), 403);
        if ($category->products()->exists() || $category->children()->exists()) {
            Notification::make()->warning()->title(__('Move what is in :name first', ['name' => $category->name]))->send();

            return;
        }
        $category->delete();
        $this->open = $this->open === $category->id ? null : $this->open;
        Notification::make()->success()->title(__(':name is deleted', ['name' => $category->name]))->send();
    }

    public function dropSet(string $name): void
    {
        abort_unless(ConfigOptionResource::canCreate(), 403);
        OptionSets::put($name, []);
    }

    /** A new category (inside another one) or an existing one, beside the page. */
    public function categoryAction(): Action
    {
        return Action::make('category')->label(__('New category'))->slideOver()->modalWidth('xl')->model(Category::class)->record(fn (array $arguments) => Category::find($arguments['category'] ?? 0))
            ->modalHeading(fn (?Category $record) => $record->name ?? __('New category'))->modalDescription(__('Categories sort the shop. Customers see one as soon as there is something to buy in it.'))
            ->modalSubmitActionLabel(fn (?Category $record) => $record ? __('Save') : __('Create'))
            ->fillForm(fn (?Category $record, array $arguments) => $record?->attributesToArray() ?? ['parent_id' => $arguments['into'] ?? null])
            ->schema(fn (Schema $schema) => array_map($this->sayCategory(...), CategoryResource::form(Schema::make($this)->model($schema->getRecord() ?? Category::class))->getComponents(withHidden: true)))
            ->action(function (array $data, ?Category $record): void {
                abort_unless($record ? CategoryResource::canEdit($record) : CategoryResource::canCreate(), 403);
                $record ? $record->update($data) : $record = Category::create($data + ['sort' => min(255, 1 + (int) Category::where('parent_id', $data['parent_id'] ?? null)->max('sort'))]);
                $this->open = $record->id;
                Notification::make()->success()->title(__(':name is ready', ['name' => $record->name]))->send();
            });
    }

    /** Products that are already there, into this category. */
    public function fillAction(): Action
    {
        return Action::make('fill')->label(__('Move products here'))->modalWidth('lg')->modalHeading(__('Move products here'))->modalSubmitActionLabel(__('Move them'))
            ->modalDescription(__('A product is in one category at a time, so it leaves the one it is in.'))
            ->schema([Select::make('products')->label('Products')->multiple()->required()->searchable()
                ->options(fn () => Product::with('category')->where('category_id', '!=', $this->asked('category'))->orderBy('name')->get()->groupBy(fn (Product $product) => $product->category->name ?? '')->map(fn ($products) => $products->pluck('name', 'id')->all())->all())])
            ->action(function (array $data, array $arguments): void {
                foreach (Product::findMany($data['products']) as $product) {
                    Shelves::moveProduct($product, (int) $arguments['category'], Product::where('category_id', $arguments['category'])->orderBy('sort')->orderBy('id')->pluck('id')->push($product->id)->all());
                }
                $this->open = (int) $arguments['category'];
            });
    }

    /** To another category without dragging. */
    public function placeAction(): Action
    {
        return Action::make('place')->label(__('Move to…'))->modalWidth('md')->modalHeading(__('Move to…'))->modalSubmitActionLabel(__('Move'))
            ->schema([Select::make('into')->label('Category')->searchable()->placeholder(fn () => $this->asked('kind') === 'category' ? __('No, it stands by itself') : null)
                ->required(fn () => $this->asked('kind') !== 'category')
                ->options(fn () => $this->places($this->asked('kind') === 'category' ? Shelves::under((int) $this->asked('id')) : []))])
            ->action(function (array $data, array $arguments): void {
                $this->put((string) $arguments['kind'], (int) $arguments['id'], filled($data['into']) ? (int) $data['into'] : null, []);
            });
    }

    /** Which products an option is on. */
    public function useAction(): Action
    {
        return Action::make('use')->label(__('Choose products'))->modalWidth('lg')->record(fn (array $arguments) => ConfigOption::find($arguments['option'] ?? 0))
            ->modalHeading(fn (?ConfigOption $record) => __('Products with :name', ['name' => $record->name ?? '']))->modalSubmitActionLabel(__('Save'))
            ->fillForm(fn (?ConfigOption $record) => ['products' => $record?->products()->pluck('products.id')->all()])
            ->schema([Select::make('products')->label('Products')->multiple()->searchable()->options(fn () => Product::orderBy('name')->pluck('name', 'id')->all())])
            ->action(function (array $data, ?ConfigOption $record): void {
                abort_unless($record && ConfigOptionResource::canEdit($record), 403);
                $record->products()->sync($data['products']);
                Notification::make()->success()->title(__('Saved'))->send();
            });
    }

    /** A set of options, or the products it goes on. */
    public function setAction(): Action
    {
        return Action::make('set')->label(__('New set'))->modalWidth('lg')->modalHeading(fn (array $arguments) => $arguments['set'] ?? __('New set'))
            ->modalDescription(__('Options that go together. A product gets all of them at once.'))->modalSubmitActionLabel(__('Save'))
            ->fillForm(fn (array $arguments) => ['name' => $arguments['set'] ?? '', 'options' => OptionSets::all()[$arguments['set'] ?? ''] ?? []])
            ->schema([TextInput::make('name')->label('Name of the set')->required()->maxLength(60),
                Select::make('options')->label('Options')->multiple()->required()->searchable()->options(fn () => ConfigOption::whereNull('parent_id')->orderBy('sort')->pluck('name', 'id')->all()),
                Select::make('products')->label('Put them on these products')->multiple()->searchable()->options(fn () => Product::orderBy('name')->pluck('name', 'id')->all())->helperText('What the products have already stays.')])
            ->action(function (array $data, array $arguments): void {
                abort_unless(ConfigOptionResource::canCreate(), 403);
                if (($arguments['set'] ?? $data['name']) !== $data['name']) {
                    OptionSets::put($arguments['set'], []);
                }
                OptionSets::put($data['name'], $data['options']);
                foreach (ConfigOption::findMany($data['options']) as $option) {
                    abort_unless(ConfigOptionResource::canEdit($option), 403);
                    $option->products()->syncWithoutDetaching($data['products'] ?? []);
                }
                Notification::make()->success()->title(__('Set saved'))->send();
            });
    }

    /** What the open panel is about. Its fields do not get the arguments themselves. */
    private function asked(string $key): mixed
    {
        return $this->mountedActions[0]['arguments'][$key] ?? null;
    }

    /** @return array<int, string> every category with the ones it is in */
    private function places(array $not): array
    {
        $all = Category::orderBy('sort')->orderBy('id')->get(['id', 'name', 'parent_id'])->keyBy('id');
        $path = function (Category $category) use ($all): string {
            $names = [$category->name];
            while (count($names) < 9 && ($category = $all->get($category->parent_id))) {
                array_unshift($names, $category->name);
            }

            return implode(' / ', $names);
        };

        return $all->reject(fn (Category $category) => in_array($category->id, $not, true))->map($path)->sort()->all();
    }

    /** What a product costs first, in words. */
    public static function price(Product $product): ?string
    {
        foreach ($product->plans as $plan) {
            if ($plan->type === 'free') {
                return __('Free');
            }
            $price = $plan->prices->firstWhere('currency_code', Figures::currency()) ?? $plan->prices->first();
            if ($price) {
                return Figures::money((float) $price->price, $price->currency_code) . ($plan->type === 'recurring' ? ' / ' . ($plan->billing_period > 1 ? "$plan->billing_period " : '') . __((string) $plan->billing_unit) : '');
            }
        }

        return null;
    }

    protected function getViewData(): array
    {
        $see = ['categories' => CategoryResource::canViewAny(), 'products' => ProductResource::canViewAny(), 'options' => ConfigOptionResource::canViewAny()];
        if (!$see['categories']) {
            $this->show = 'options';
        }
        $drafts = [];
        foreach (['products' => CreateProduct::class, 'options' => CreateConfigOption::class] as $kind => $page) {
            foreach ($see[$kind] ? $page::drafts($page::getResource()::getSlug()) : [] as $draft) {
                $drafts[] = $draft + ['url' => $page::getResource()::getUrl('create', ['draft' => $draft['id']])];
            }
        }
        if ($this->show === 'options') {
            abort_unless($see['options'], 403);

            return compact('see', 'drafts') + ['options' => ConfigOption::whereNull('parent_id')->with('products:id,name')->withCount('children')->orderBy('sort')->orderBy('id')->get(), 'sets' => OptionSets::all(), 'reads' => OptionVariables::all()];
        }
        $products = $see['products'] ? Product::with(['plans.prices', 'server:id,name'])->orderBy('sort')->orderBy('id')->get() : new Collection();
        $categories = Category::orderBy('sort')->orderBy('id')->get();
        $inside = $products->groupBy('category_id');
        $below = $categories->groupBy(fn (Category $category) => $category->parent_id ?? 0);
        // Paymenter's own rule for what is in the shop: a category with categories in it, or with a product that is not hidden.
        $shown = $categories->mapWithKeys(fn (Category $category) => [$category->id => isset($below[$category->id]) || ($inside[$category->id] ?? collect())->contains('hidden', false)]);
        $here = $this->open ? $categories->firstWhere('id', $this->open) : null;

        return compact('see', 'drafts', 'categories', 'products', 'inside', 'below', 'shown', 'here') + ['priceless' => $products->filter(fn (Product $product) => self::price($product) === null)->count()];
    }
}
