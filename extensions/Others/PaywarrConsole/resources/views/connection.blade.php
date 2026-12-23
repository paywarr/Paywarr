<div class="c-guided">
    <header class="c-head"><div><a class="c-back" href="{{ \Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Integrations::getUrl() }}" wire:navigate><x-filament::icon icon="ri-arrow-left-line" />{{ __('Integration Center') }}</a><h1>{{ $this->getTitle() }}</h1><p>{{ $this->getSubheading() }}</p></div>
        <div class="c-do"><x-filament::actions :actions="$this->getCachedHeaderActions()" /></div></header>
    {{ $this->content }}
    <x-filament-actions::modals />
</div>
