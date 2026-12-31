@php use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Start; @endphp
<div class="c-guided c-connection" data-c-guard="{{ __('Leave without saving? What you filled in is lost.') }}">
    <header class="c-head"><div><a class="c-back" href="{{ Start::getUrl() }}" wire:navigate><x-filament::icon icon="ri-arrow-left-line" />{{ __('Getting started') }}</a><h1>{{ $this->getTitle() }}</h1><p>{{ __($this::GUIDES[$guide][1]) }}</p></div>
        <div class="c-do"><button type="button" class="c-button" wire:click="keepDraft" wire:loading.attr="disabled" wire:target="keepDraft"><x-filament::icon icon="ri-draft-line" />{{ __('Save draft') }}</button></div></header>
    @if ($this->draft)<p class="c-note c-drafted">{{ $guide === 'mail' ? __('This is your draft. Fill in the password again.') : __('This is your draft.') }} <button type="button" wire:click="startOver">{{ __('Start over') }}</button></p>@endif
    <div class="c-composer"><div class="c-composer-form" @if ($guide === 'shop' && !$this->draft && ($this->data['timezone'] ?? '') === 'UTC') x-init="const zone = Intl.DateTimeFormat().resolvedOptions().timeZone; if (zone && zone !== 'UTC') $wire.zone(zone)" @endif>{{ $this->content }}</div></div>
    <x-filament-actions::modals />
</div>
