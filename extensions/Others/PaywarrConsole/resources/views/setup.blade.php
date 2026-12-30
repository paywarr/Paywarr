@php([$groups, $shown] = [$this->groups(), $this->shown()])
@php($walks = \Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Walkthrough::canAccess() ? array_map(fn ($guide) => \Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Walkthrough::getUrl(['guide' => $guide]), ['shop' => 'shop', 'mail' => 'mail']) : [])
<div class="c-page c-set" data-c-guard="{{ __('Leave without saving? What you filled in is lost.') }}" data-c-settings="{{ json_encode($shown) }}"
    data-one="{{ __('One change not saved') }}" data-many="{{ __(':count changes not saved') }}" data-found="{{ trans_choice('{1} one setting found|[2,*] :count settings found', 2, ['count' => ':n']) }}" data-found-one="{{ trans_choice('{1} one setting found|[2,*] :count settings found', 1) }}"
    data-none="{{ __('No setting has these words.') }}" data-before="{{ __('before: :name') }}">
    <header class="c-head"><div><h1>{{ __('All settings') }}</h1><p>{{ __(':count settings in :groups groups. Search, or choose a group.', ['count' => count($shown), 'groups' => count($groups)]) }}</p></div></header>
    <label class="c-setup-find"><x-filament::icon icon="ri-search-line" /><input type="search" data-c-setting placeholder="{{ __('Search: tax, logo, reminder, smtp …') }}" aria-label="{{ __('Search all settings') }}" autocomplete="off"></label>
    <div wire:ignore data-c-set-found hidden><p class="c-note" role="status"></p><ul class="c-set-hits"></ul></div>
    <form class="c-set-body" wire:submit="save" novalidate>
        <nav class="c-set-nav" aria-label="{{ __('Setting groups') }}">
            @foreach ($groups as $id => $one)
                <a href="?group={{ $id }}" data-c-to-group="{{ $id }}" @if ($id === $group) aria-current="page" @endif><x-filament::icon :icon="$one['icon']" />{{ $one['label'] }}</a>
            @endforeach
        </nav>
        <div class="c-set-forms">
            @foreach ($groups as $id => $one)
                <div @class(['c-set-top', 'is-on' => $id === $group]) data-c-group="{{ $id }}"><h2>{{ $one['label'] }}</h2><p>{{ $one['about'] }}</p>@if (isset($walks[$id]))<a class="c-button" href="{{ $walks[$id] }}" wire:navigate><x-filament::icon icon="ri-route-line" />{{ __('Set up step by step') }}</a>@endif</div>
            @endforeach
            {{ $this->form }}
            {{ $this->membership }}
            <div class="c-set-save" role="status" wire:ignore data-c-set-save hidden>
                <span></span><button type="button" class="c-set-undo" wire:click="undo">{{ __('Undo changes') }}</button><button type="submit" class="c-button is-main">{{ __('Save') }}</button>
            </div>
        </div>
    </form>
    <x-filament-actions::modals />
</div>
