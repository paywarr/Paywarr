<div class="flex flex-col gap-2 w-full col-span-1">
    @if(config('settings.tos'))
    <x-form.checkbox wire:model="tos" name="tos">
        {{ __('product.tos') }}
        <a href="{{ config('settings.tos') }}" target="_blank" class="text-primary hover:text-primary/80">
            {{ __('product.tos_link') }}
        </a>
    </x-form.checkbox>
    @endif

    <div class="flex flex-row justify-end gap-2">
        <x-button.primary wire:click="checkout" class="h-fit" wire:loading.attr="disabled">
            <x-loading target="checkout" />
            <div wire:loading.remove wire:target="checkout">
                {{-- Paymenter has one word for two steps; ours are data/words.php's, in English. --}}
                {{ __('product.checkout') === 'Add to cart' ? __('Place order') : __('product.checkout') }}
            </div>
        </x-button.primary>
    </div>
</div>
