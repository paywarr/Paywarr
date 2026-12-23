@php($p = $this->preview())
<div class="c-composer">
    <form wire:submit="create" class="c-composer-form">{{ $this->form }}</form>
    <aside class="c-preview" aria-label="{{ __('How customers see it') }}">
        <p>{{ __('How customers see it') }}</p>
        <article @class(['is-hidden' => $p['hidden']])>
            <small>{{ $p['category'] ?? __('Category') }}</small>
            <h2>{{ $p['name'] !== '' ? $p['name'] : __('Product name') }}</h2>
            @foreach (array_slice($p['prices'], 0, 3) as [$plan, $amount, $period])<p class="c-preview-price"><strong>{{ $amount }}</strong><span>{{ $period }}</span>@if (count($p['prices']) > 1)<em>{{ $plan }}</em>@endif</p>@endforeach
            <p class="c-preview-text">{{ \Illuminate\Support\Str::limit($p['text'], 160) ?: __('What customers get, in a sentence or two.') }}</p>
            <span class="c-preview-buy">{{ __('Choose') }}</span>
        </article>
        <ul><li><x-filament::icon icon="ri-server-line" />{{ $p['server'] ? __('Delivered by :server', ['server' => $p['server']]) : __('You deliver it yourself') }}</li><li><x-filament::icon icon="ri-stack-line" />{{ filled($p['stock']) ? __(':count in stock', ['count' => $p['stock']]) : __('No stock limit') }}</li><li><x-filament::icon icon="{{ $p['hidden'] ? 'ri-eye-off-line' : 'ri-eye-line' }}" />{{ $p['hidden'] ? __('Hidden in the shop') : __('Visible in the shop') }}</li></ul>
    </aside>
    <x-filament-actions::modals />
</div>
