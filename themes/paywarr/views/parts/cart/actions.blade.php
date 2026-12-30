<div class="flex flex-row gap-2">
    @if ($item->product->allow_quantity == 'combined')
    <div class="flex flex-row gap-1 items-center mr-4">
        <x-button.secondary
            wire:click="updateQuantity({{ $item->id }}, {{ $item->quantity - 1 }})"
            class="h-full !w-fit">
            -
        </x-button.secondary>
        <x-form.input class="h-10 text-center" disabled divClass="!mt-0 !w-14" value="{{ $item->quantity }}" name="quantity" />
        <x-button.secondary
            wire:click="updateQuantity({{ $item->id }}, {{ $item->quantity + 1 }});"
            class="h-full !w-fit">
            +
        </x-button.secondary>
    </div>
    @endif
    <a href="{{ route('products.checkout', [$item->product->category, $item->product, 'edit' => $item->id]) }}"
        wire:navigate>
        <x-button.primary class="h-fit w-fit">
            {{ __('product.edit') }}
        </x-button.primary>
    </a>
    <x-button.danger wire:click="removeProduct({{ $item->id }})" class="h-fit !w-fit">
        <x-loading target="removeProduct({{ $item->id }})" />
        <div wire:loading.remove wire:target="removeProduct({{ $item->id }})">
            {{ __('product.remove') }}
        </div>
    </x-button.danger>
</div>
