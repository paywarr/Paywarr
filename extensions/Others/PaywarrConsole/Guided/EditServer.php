<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Admin\Resources\ProductResource;
use App\Admin\Resources\ServerResource;
use App\Admin\Resources\ServerResource\Pages\EditServer as Page;
use App\Helpers\ExtensionHelper;
use App\Models\Product;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Paymenter\Extensions\Others\PaywarrConsole\Map;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\MediaServers;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

class EditServer extends Page
{
    use Guided {
        steps as plainSteps;
        fillForm as fillGuided;
        getHeaderActions as guidedActions;
    }
    use MediaServer;

    protected function steps(array $loose): array
    {
        return $this->isMedia() ? $this->mediaSteps() : $this->plainSteps($loose);
    }

    private function server(): Server
    {
        $server = $this->getRecord();
        assert($server instanceof Server);

        return $server;
    }

    protected function fillForm(): void
    {
        // What kind of server it is decides which fields there are, so it is known before the form is made.
        $this->data = $this->mutateFormDataBeforeFill($this->server()->attributesToArray());
        $this->fillGuided();
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data = parent::mutateFormDataBeforeFill($data);
        if (($data['extension'] ?? null) === 'Paywarr' && class_exists(MediaServers::class)) {
            // The saved key never goes to the browser; left empty, it is kept.
            $data['settings']['api_key'] = null;
            $data['settings']['connection_type'] = Paywarr::serverType(ExtensionHelper::settingsToArray($this->server()->settings));
            $data['defaults'] = MediaServers::defaults($this->server());
            $this->answer = Connections::health()['server:' . $this->server()->id] ?? null;
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = parent::mutateFormDataBeforeSave($data);
        if ($this->isMedia()) {
            // What was not shown keeps its value, whichever of Paymenter's pages is behind this one.
            $data['settings'] = array_filter((array) ($data['settings'] ?? []), fn ($value, $key) => $key !== 'api_key' || filled($value), ARRAY_FILTER_USE_BOTH) + ExtensionHelper::settingsToArray($this->server()->settings);
        }

        return $data;
    }

    protected function afterSave(): void
    {
        if ($this->isMedia()) {
            $this->keepRest($this->server()->refresh());
            $this->data['settings']['api_key'] = null;
            $this->js('$wire.look()');
        }
        $this->dispatch('c-kept');
    }

    /** What can be chosen is asked for when the page is open, so a server that is down never keeps the page away. */
    public function look(): void
    {
        if ($this->isMedia()) {
            $this->ask();
            Connections::remember('server:' . $this->server()->id, $this->answer);
        }
    }

    protected function getHeaderActions(): array
    {
        $actions = $this->guidedActions();
        if (!$this->isMedia()) {
            return $actions;
        }
        $server = $this->server();
        $defaults = MediaServers::defaults($server);
        $behind = Product::where('server_id', $server->id)->with('settings')->orderBy('name')->get()->filter(fn (Product $product) => ProductResource::canEdit($product) && MediaServers::differs($product, $defaults) !== []);

        return [
            Action::make('follow')->label('Update products')->icon('ri-refresh-line')->color('gray')->visible($behind->isNotEmpty())
                ->modalHeading(__('Give products these settings'))->modalDescription(__('These products have settings of their own. The ones you choose get what is saved here instead, and that also applies to their current customers.'))
                ->schema([CheckboxList::make('products')->label('Products')->required()->options(fn () => $behind->pluck('name', 'id')->all())->bulkToggleable()])
                ->action(function (array $data) use ($server, $behind): void {
                    $changed = MediaServers::follow($server, array_intersect(array_map('intval', $data['products']), $behind->modelKeys()));
                    Notification::make()->success()->title(trans_choice('{1} One product updated|[2,*] :count products updated', $changed))->send();
                }),
            Action::make('duplicateServer')->label('Duplicate')->icon('ri-file-copy-line')->color('gray')->visible(ServerResource::canCreate())->requiresConfirmation()
                ->modalHeading(__('Duplicate :name?', ['name' => $server->name]))->modalDescription(__('The copy has the same connection and choices. Change its address and name on the next page. The products stay here.'))
                ->action(function () use ($server): void {
                    abort_unless(ServerResource::canCreate(), 403);
                    $this->dispatch('c-kept');
                    $this->redirect(Map::fromCenter(ServerResource::getUrl('edit', ['record' => MediaServers::copy($server, __(':name copy', ['name' => $server->name]))])), navigate: true);
                }),
            ...$actions,
        ];
    }

    /** The panel above the fields: how the server is doing, how full it is and what it delivers. */
    public function stand(): ?array
    {
        if (!$this->isMedia()) {
            return null;
        }
        $server = $this->server();
        $lines = [];
        foreach (MediaServers::room($server) as $row) {
            $lines[] = ['ri-group-line', $row['max'] === null ? trans_choice('{0} No customers yet|{1} One customer|[2,*] :count customers', $row['used']) : __(':used of :max places taken', ['used' => $row['used'], 'max' => $row['max']]), null];
        }
        if ($this->libraries !== []) {
            $lines[] = ['ri-film-line', trans_choice('{1} One library|[2,*] :count libraries', count($this->libraries)), null];
        }
        foreach (Product::where('server_id', $server->id)->orderBy('name')->limit(12)->get() as $product) {
            $lines[] = ['ri-price-tag-3-line', $product->name, ProductResource::canEdit($product) ? ProductResource::getUrl('edit', ['record' => $product]) : null];
        }
        if (ProductResource::canCreate()) {
            $lines[] = ['ri-add-line', __('Create a product for it'), ProductResource::getUrl('create', ['server_id' => $server->id])];
        }

        return ['icon' => 'ri-server-line', 'tone' => $this->answer === null ? 'calm' : ($this->answer['ok'] ? 'good' : 'bad'), 'title' => $this->answer === null ? __('Asking…') : ($this->answer['ok'] ? __('Works') : __('No answer')),
            'text' => $this->answer ? __($this->answer['text'], $this->answer['with'] ?? []) : __('The answer shows here in a moment.'), 'test' => true, 'lines' => $lines];
    }
}
