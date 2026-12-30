<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Admin\Resources\ProductResource;
use App\Admin\Resources\ServerResource;
use App\Admin\Resources\ServerResource\Pages\CreateServer as Page;
use App\Helpers\ExtensionHelper;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;
use Paymenter\Extensions\Others\PaywarrConsole\Drafts;
use Paymenter\Extensions\Others\PaywarrConsole\Map;
use Paymenter\Extensions\Servers\Paywarr\MediaServers;

class CreateServer extends Page
{
    use Drafts;
    use Guided {
        steps as plainSteps;
        fillForm as fillGuided;
        getTitle as plainTitle;
    }
    use MediaServer;

    protected function fillForm(): void
    {
        $this->fillGuided();
        // A media server is what this shop sells access to; another kind is chosen in the gallery, by its extension.
        if (blank($this->data['extension'] ?? null) && class_exists(MediaServers::class)) {
            $this->data['extension'] = 'Paywarr';
        }
        $type = request()->query('connection_type');
        if ($this->isMedia() && is_string($type) && isset(MediaServers::TYPES[$type])) {
            $this->data['settings']['connection_type'] = $type;
            $this->data['name'] = $this->suggested(MediaServers::TYPES[$type]);
            $this->firstStep = 2;
        }
        $this->cacheSchema('form', null); // Its steps follow what was filled in just now.
    }

    /** No key and no password: only what the extension calls an ordinary setting is kept. */
    protected function withoutSecrets(array $data): array
    {
        $plain = [];
        if (filled($data['extension'] ?? null)) {
            foreach (ExtensionHelper::getConfig('server', $data['extension'], (array) ($data['settings'] ?? [])) as $setting) {
                if (($setting['type'] ?? '') !== 'password' && empty($setting['encrypted']) && $setting['name'] !== 'api_key') {
                    $plain[$setting['name']] = true;
                }
            }
        }

        return ['settings' => array_intersect_key((array) ($data['settings'] ?? []), $plain)] + $data;
    }

    protected function draftWhere(): string
    {
        return 'Only you can see it. Keys and passwords are not kept.';
    }

    public function getTitle(): string|Htmlable
    {
        return $this->isMedia() ? __('New media server') : $this->plainTitle();
    }

    private function suggested(string $type): string
    {
        $names = Server::pluck('name')->map(fn ($name) => mb_strtolower($name))->all();
        for ($n = 1, $name = $type; in_array(mb_strtolower($name), $names, true); $name = "$type $n") {
            $n++;
        }

        return $name;
    }

    protected function steps(array $loose): array
    {
        return $this->isMedia() ? $this->mediaSteps() : $this->plainSteps($loose);
    }

    protected function afterCreate(): void
    {
        $server = $this->getRecord();
        $this->dropDraft((string) $this->draft);
        if (!$this->isMedia() || !$server instanceof Server) {
            return;
        }
        $this->keepRest($server);
        if (($takes = (array) ($this->data['takes'] ?? [])) !== []) {
            $may = array_filter($takes, fn ($id) => ProductResource::canEdit(\App\Models\Product::findOrFail($id)));
            MediaServers::take($server, $may);
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        $server = $this->getRecord();

        return !$this->isMedia() || !$server instanceof Server ? parent::getCreatedNotification() : Notification::make()->success()->title(__(':name is on', ['name' => $server->name]))->body(__('Next, create what customers can buy.'))->persistent()
            ->actions(ProductResource::canCreate() ? [Action::make('product')->label(__('Create a product for it'))->button()->url(ProductResource::getUrl('create', ['server_id' => $server->id]))] : []);
    }

    protected function getRedirectUrl(): string
    {
        return $this->isMedia() ? Map::fromCenter(ServerResource::getUrl('edit', ['record' => $this->getRecord()])) : parent::getRedirectUrl();
    }
}
