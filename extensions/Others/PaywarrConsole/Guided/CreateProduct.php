<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Admin\Resources\ProductResource;
use App\Admin\Resources\ProductResource\Pages\CreateProduct as Page;
use App\Helpers\ExtensionHelper;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Paymenter\Extensions\Others\PaywarrConsole\Drafts;

class CreateProduct extends Page
{
    use Drafts;
    use Guided, ProductSteps {
        ProductSteps::steps insteadof Guided;
        Guided::steps as plainSteps;
        Guided::fillForm as fillGuided;
    }

    protected function fillForm(): void
    {
        $this->fillGuided();
        if (!self::knows()) {
            return;
        }
        if ($this->draft === null) {
            $asked = $this->server();
            $this->kindChosen($asked && $asked->extension !== 'Paywarr' ? 'other' : 'access', '');
            if ($asked) {
                $this->startSettings();
            }
        } elseif (!isset(self::servers($this->kind())[$this->data['server_id'] ?? 0])) {
            // The server is gone since the draft was made.
            [$this->data['server_id'], $this->data['settings']] = [null, []];
        }
        $this->cacheSchema('form', null); // Its steps follow what was filled in just now.
    }

    /** Another service server may have a password among its product settings. */
    protected function withoutSecrets(array $data): array
    {
        if (($server = $this->server()) && $server->extension !== 'Paywarr') {
            foreach (ExtensionHelper::getProductConfigOnce($server, (array) ($data['settings'] ?? [])) as $setting) {
                if (($setting['type'] ?? '') === 'password' || !empty($setting['encrypted'])) {
                    unset($data['settings'][$setting['name']]);
                }
            }
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $product = $this->getRecord();
        assert($product instanceof Product);
        $this->keepOptions($product);
        $this->dropDraft((string) $this->draft);
    }

    protected function getCreatedNotification(): ?Notification
    {
        $product = $this->getRecord();
        assert($product instanceof Product);

        return Notification::make()->success()->title(__(':name is ready', ['name' => $product->name]))->body($product->hidden ? __('It is hidden in the shop until you show it.') : __('Customers can buy it now.'))->persistent()
            ->actions([Action::make('shop')->label(__('See it in the shop'))->button()->url(route('products.show', ['category' => $product->category, 'product' => $product->slug]), shouldOpenInNewTab: true)->visible(!$product->hidden),
                Action::make('another')->label(__('Create another'))->link()->url(ProductResource::getUrl('create', ['category_id' => $product->category_id]))]);
    }
}
