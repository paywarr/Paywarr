@props(['kind' => 'page', 'title' => null, 'back' => null])
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="pw-frame {{ $kind === 'auth' ? 'pd-door-page' : 'pw-frame-page pd-page' }}">
    @if($kind === 'auth')
    <section class="pd-card pd-form">{{ $slot }}</section>
    {{-- Only for somebody on the way to buying. --}}
    @if(request()->routeIs('login', 'register') && str_ends_with((string) parse_url(session('url.intended', ''), PHP_URL_PATH), '/cart'))<p class="pd-soft">{{ __('paywarr-theme::overview.secure') }}</p>@endif
    @else
    @if($back)<a class="pw-back" href="{{ $back[0] }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ $back[1] }}</a>@endif
    <header class="pd-head"><h1>{{ $title ?? __('navigation.account') }}</h1></header>
    @if($kind === 'account')
    <x-navigation.account-tabs />
    <div class="pd-card pw-sets">{{ $slot }}</div>
    @else
    {{ $slot }}
    @endif
    @endif
</div>
