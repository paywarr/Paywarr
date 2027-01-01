{{-- Cancelling a subscription: when it ends, what happens then, and why. Paymenter's own form (Livewire\Services\Cancel): "type" and "reason" are its
    fields and it asks for both; only the words and the choice between two dates instead of a list are ours. --}}
@php
    // A period that has run out can wait a few days for the shop's own suspension: no date is promised then.
    $ends = $service->expires_at?->isFuture() ? $service->expires_at->translatedFormat('j F Y') : null;
    $ways = [
        'end_of_period' => [$ends ? __('On :date', ['date' => $ends]) : __('When the period is over'), $ends
            ? __('You keep your access until then. After that it closes, and no new invoices are made.')
            : __('What you have paid for has run out, so your access closes soon. No new invoices are made.')],
        'immediate' => [__('Now'), __('Your access closes as soon as you confirm. The days you have already paid for are not refunded automatically.')],
    ];
    if (!$service->expires_at) {
        unset($ways['end_of_period']);
    }
@endphp
<div class="flex flex-col gap-4">
    <fieldset class="grid gap-3">
        <legend class="text-sm font-medium mb-2">{{ __('When should it end?') }}</legend>
        @foreach($ways as $value => [$when, $what])
        <label class="flex items-start gap-4 p-4 border border-neutral rounded-lg cursor-pointer">
            <input type="radio" name="type" value="{{ $value }}" wire:model="type" class="size-5 shrink-0 text-primary" />
            <span>
                <span class="block font-semibold">{{ $when }}</span>
                <span class="block text-sm mt-1">{{ $what }}</span>
            </span>
        </label>
        @endforeach
    </fieldset>

    <x-form.textarea name="reason" :label="__('Why are you cancelling?')" maxlength="255" required wire:model="reason" />

    <div class="flex flex-wrap justify-end gap-3">
        <x-button.secondary type="button" class="!w-fit" x-on:click="$el.closest('[role=dialog]').querySelector('[x-ref=close] button').click()">
            {{ __('Keep subscription') }}
        </x-button.secondary>
        <x-button.danger class="!w-fit" wire:confirm="{{ __('Are you sure?') }}" wire:click="cancelService" wire:loading.attr="disabled" wire:target="cancelService">
            {{ __('Cancel subscription') }}
        </x-button.danger>
    </div>
</div>
