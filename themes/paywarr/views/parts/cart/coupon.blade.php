<div class="font-semibold flex items-end gap-2">
    @if(!$coupon)
    <x-form.input wire:model="coupon" name="coupon" label="Coupon" />
    <x-button.primary wire:click="applyCoupon" class="h-fit !w-fit mb-0.5" wire:loading.attr="disabled">
        <x-loading target="applyCoupon" />
        <div wire:loading.remove wire:target="applyCoupon">
            {{ __('product.apply') }}
        </div>
    </x-button.primary>
    @else
    <div class="flex justify-between items-center w-full">
        <h4 class="text-center w-full">{{ $coupon->code }}</h4>
        <x-button.secondary wire:click="removeCoupon" class="h-fit !w-fit">
            {{ __('product.remove') }}
        </x-button.secondary>
    </div>
    @endif
</div>
