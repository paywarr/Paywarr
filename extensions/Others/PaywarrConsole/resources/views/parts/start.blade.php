@php($must = array_filter($items, fn ($one) => !$one['optional']))
@php($ready = count(array_filter($must, fn ($one) => $one['done'])))
@php($next = current(array_filter($must, fn ($one) => !$one['done']))['id'] ?? null)
<section class="c-ready" aria-label="{{ __('Getting started') }}">
    <header><div><h2>{{ $next === null ? __('Ready to open') : __('Get the shop ready') }}</h2><p>{{ __(':done of :all are ready. Stop whenever you like and go on later.', ['done' => $ready, 'all' => count($must)]) }}</p></div>
        <a class="c-button {{ $next === null ? 'is-main' : '' }}" href="{{ url('/') }}" target="_blank" rel="noopener"><x-filament::icon icon="ri-external-link-line" />{{ __('See the shop') }}</a></header>
    <progress max="{{ max(1, count($must)) }}" value="{{ $ready }}" aria-label="{{ __('Ready') }}"></progress>
    <ol>@foreach ($items as $one)
        @php($bad = $one['done'] && in_array($one['standing']['state'] ?? '', ['error', 'look'], true))
        <li data-c-start="{{ $one['id'] }}" data-tone="{{ $bad ? \Paymenter\Extensions\Servers\Paywarr\Admin\Standing::WORDS[$one['standing']['state']][1] : ($one['done'] ? 'good' : 'calm') }}"><span class="c-ready-dot"><x-filament::icon :icon="$one['done'] && !$bad ? 'ri-check-line' : $one['icon']" /></span>
            <div><strong>{{ __($one['name']) }}</strong><p>@if ($bad){{ $one['standing']['name'] }}: {{ $one['standing']['says'] }}@elseif ($one['done']){{ __('In place') }}@elseif ($one['begun']){{ __('You have a draft') }}@else{{ __($one['about']) }}@endif</p></div>
            <a class="c-button {{ $one['id'] === $next ? 'is-main' : '' }}" href="{{ $bad && $one['standing']['url'] ? $one['standing']['url'] : $one['url'] }}" wire:navigate>{{ $bad ? __('Look') : ($one['done'] ? (in_array($one['id'], ['media', 'product', 'payment'], true) ? __('Add another') : __('Edit')) : ($one['begun'] ? __('Continue') : __('Begin'))) }}<span class="c-sr"> {{ __($one['name']) }}</span></a></li>
    @endforeach</ol>
</section>
