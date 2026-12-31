@php use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Integrations; @endphp
<div class="c-guided c-connection" data-c-guard="{{ __('Leave without saving? What you filled in is lost.') }}" @if ($connection) wire:init="look" @endif>
    <header class="c-head"><div><a class="c-back" href="{{ $connection ? Integrations::getUrl() : Integrations::getUrl(['add' => 1]) }}" wire:navigate><x-filament::icon icon="ri-arrow-left-line" />{{ $connection ? __('Integration Center') : __('Add integration') }}</a><h1>{{ $this->getTitle() }}</h1><p>{{ __($about['about']) }}</p></div>
        <div class="c-do">@if ($about['more'])@include('paywarr-console::parts.mode')@endif@if (!$connection)<button type="button" class="c-button" wire:click="keepDraft" wire:loading.attr="disabled" wire:target="keepDraft"><x-filament::icon icon="ri-draft-line" />{{ __('Save draft') }}</button>@endif<x-filament::actions :actions="$this->getCachedHeaderActions()" /></div></header>
    @if ($stand)@include('paywarr-console::parts.stand')@endif
    @if (!$connection && $this->draft)<p class="c-note c-drafted">{{ __('This is your draft. Fill in the key again.') }} <button type="button" wire:click="startOver">{{ __('Start over') }}</button></p>@endif
    <div class="c-composer"><div class="c-composer-form">{{ $this->content }}
        @if ($connection)<div class="c-save"><button type="submit" form="form" class="c-button is-main" wire:loading.attr="disabled" wire:target="save">{{ __('Save') }}</button></div>@endif</div></div>
    <x-filament-actions::modals />
</div>
