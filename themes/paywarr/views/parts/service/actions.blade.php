<div class="mt-2 flex flex-row gap-2 flex-wrap hub-secondary-actions">
    @if($service->upgradable)
    <a href="{{ route('services.upgrade', $service->id) }}">
        <x-button.primary class="h-fit !w-fit">
            <span>{{ __('services.upgrade') }}</span>
        </x-button.primary>
    </a>
    @endif
    @if($service->upgrade()->where('status', 'pending')->exists())
    <x-button.primary class="h-fit !w-fit"
        @click="Alpine.store('notifications').addNotification([{message: {{ \Illuminate\Support\Js::from(__('services.upgrade_pending')) }}, type: 'error'}])">
        <span>{{ __('services.upgrade') }}</span>
    </x-button.primary>
    @endif
    @if($service->cancellable)
    <x-button.danger class="h-fit !w-fit" wire:click="$set('showCancel', true)">
        <span wire:loading.remove wire:target="$set('showCancel', true)">{{ __('services.cancel')
            }}</span>
        <x-loading target="$set('showCancel', true)" />
    </x-button.danger>
    @endif
    @if($showCancel)
    <x-modal open="true"
        title="{{ __('services.cancellation', ['service' => $service->product->name]) }}"
        width="max-w-3xl">
        <livewire:services.cancel :service="$service" />
        <x-slot name="closeTrigger">
            <div class="flex gap-4">
                <button wire:click="$set('showCancel', false)" @click="open = false"
                    class="text-primary-100">
                    <x-ri-close-fill class="size-6" />
                </button>
            </div>
        </x-slot>
    </x-modal>
    @endif
</div>
<div class="mt-2 flex flex-row gap-2 flex-wrap hub-secondary-actions">
    @foreach ($buttons as $button)
    <!-- If the button has a function then call it when clicked -->
    @if (isset($button['function']))
    <x-button.primary class="h-fit !w-fit" wire:click="goto('{{ $button['function'] }}')">
        {{ $button['label'] }}
    </x-button.primary>
    @else
    <a href="{{ $button['url'] }}"
        @if(!empty($button['target'])) target="{{ $button['target'] }}" @endif
        @if(($button['target'] ?? null) === '_blank') rel="noopener noreferrer" @endif>
        <x-button.primary class="h-fit !w-fit">
            {{ $button['label'] }}
        </x-button.primary>
    </a>
    @endif
    @endforeach
</div>
