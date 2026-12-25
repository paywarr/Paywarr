<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Admin\Resources\ProductResource\Pages\EditProduct as Page;
use App\Models\ConfigOptionProduct;
use App\Models\Product;

class EditProduct extends Page
{
    use Guided, ProductSteps {
        ProductSteps::steps insteadof Guided;
        Guided::steps as plainSteps;
        Guided::fillForm as fillGuided;
    }

    protected function fillForm(): void
    {
        // What the product is decides which fields there are, so it is known before the form is made.
        $this->data = $this->mutateFormDataBeforeFill($this->product()->attributesToArray());
        $this->fillGuided();
    }

    private function product(): Product
    {
        $product = $this->getRecord();
        assert($product instanceof Product);

        return $product;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data = parent::mutateFormDataBeforeFill($data);
        if (self::knows()) {
            $data['kind'] = $this->kindOf($this->product()->server, (array) ($data['settings'] ?? []));
            $data['option_ids'] = $this->optionsBefore = ConfigOptionProduct::where('product_id', $this->product()->id)->pluck('config_option_id')->all();
        }

        return $data;
    }

    protected function afterSave(): void
    {
        if (self::knows()) {
            $this->keepOptions($this->product());
        }
        $this->dispatch('c-kept');
    }
}
