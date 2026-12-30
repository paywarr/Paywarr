<div class="c-page c-setup" data-c-setup>
    <header class="c-head"><div><h1>{{ __('Shop settings') }}</h1></div><label class="c-setup-find"><x-filament::icon icon="ri-search-line" /><input type="search" data-c-setting placeholder="{{ __('Find a setting') }}" aria-label="{{ __('Find a setting') }}" autocomplete="off"></label></header>
    <p class="c-note" data-c-setting-count role="status" data-none="{{ __('No setting has these words.') }}" data-some="{{ __(':count settings found') }}"></p>
    <div wire:ignore.self>{{ $this->form }}</div>
    <x-filament-actions::modals />
</div>
