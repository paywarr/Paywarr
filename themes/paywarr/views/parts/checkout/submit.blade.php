@if (($product->stock > 0 || !$product->stock) && $product->price()->available)
    <div>
        <x-button.primary wire:click="checkout" wire:loading.attr="disabled">
            <x-loading target="checkout" />
            <div wire:loading.remove wire:target="checkout">
                {{ __('product.checkout') }}
            </div>
        </x-button.primary>
    </div>
@endif
