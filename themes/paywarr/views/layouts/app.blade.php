{{-- Paywarr: copy of the default theme's layout; only the marked lines differ. Everything in <body> that a design arranges is in layouts/shell. --}}
@php($light = (require base_path('themes/paywarr/data/scheme.php'))())
@php($mode = (require base_path('themes/paywarr/data/modes.php'))())
@php($look = (require base_path('themes/paywarr/data/look.php'))())
{{-- Paymenter names some pages in English only, and the front page and Home alike. --}}
@php(require base_path('themes/paywarr/data/texts.php'))
@php($title = match (request()->route()?->getName()) {
    'home' => null, 'dashboard' => __('paywarr-theme::overview.places.home'), 'services', 'services.show' => __('services.services'),
    'services.upgrade' => __('services.upgrade_service'), 'tickets' => __('ticket.tickets'), 'cart' => __('product.order_summary'), default => $title ?? null })
<!DOCTYPE html>
<html class="{{ $light ? '' : 'dark' }}" lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if(in_array(app()->getLocale(), config('app.rtl_locales'))) dir="rtl" @endif>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @includeWhen($mode !== null, 'layouts.mode')
    <title>
        {{ config('app.name', 'Paymenter') }}
        @isset($title)
        - {{ $title }}
        @endisset
    </title>
    @livewireStyles
    {{-- Paywarr: the JavaScript is the default theme's own build, so it always
         matches this Paymenter version. Only the stylesheet is the Paywarr theme's. --}}
    @vite(['themes/default/js/app.js'], 'default')
    @vite(['themes/paywarr/css/app.css'], 'paywarr')
    @include('layouts.colors')
    {{-- Paywarr: the V2 surfaces, after the colours. Built with a content hash in its name, so a new version is never cached. --}}
    @vite(['themes/paywarr/css/v2.css'], 'paywarr')
    @includeIf('layouts.pack-styles')
    @include('layouts.shape')
    @include('layouts.studio')

    @if (config('settings.favicon'))
    <link rel="icon" href="{{ Storage::url(config('settings.favicon')) }}">
    @else
    {{-- Paywarr: the Paywarr mark, until a favicon is uploaded under Settings. --}}
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,{{ rawurlencode(view('components.brand-mark', ['attributes' => new \Illuminate\View\ComponentAttributeBag(['xmlns' => 'http://www.w3.org/2000/svg'])])->render()) }}">
    @endif
    @isset($title)
    <meta content="{{ isset($title) ? config('app.name', 'Paymenter') . ' - ' . $title : config('app.name', 'Paymenter') }}" property="og:title">
    <meta content="{{ isset($title) ? config('app.name', 'Paymenter') . ' - ' . $title : config('app.name', 'Paymenter') }}" name="title">
    @endisset
    @isset($description)
    <meta content="{{ $description }}" property="og:description">
    <meta content="{{ $description }}" name="description">
    @endisset
    @isset($image)
    <meta content="{{ $image }}" property="og:image">
    <meta content="{{ $image }}" name="image">
    @endisset

    <meta name="theme-color" content="{{ (require base_path('themes/paywarr/data/color.php'))('night-background') }}">

    {!! hook('head') !!}
</head>

{{-- Paywarr: light or dark follows the design's background color; a design that is both follows the class on <html> (layouts/mode). "theme" stays defined for anything that reads it. --}}
@php($privateGuest = app()->bound('wizarr.guestLocked') && app('wizarr.guestLocked'))
<body data-paywarr-theme="{{ config('settings.theme') }}" data-pw-page="{{ $look['page'] }}" @if(request()->routeIs('cart', 'products.checkout', 'invoices.show', 'services.upgrade', 'account.*', 'login', 'register', 'password.*', '2fa', 'verification.*')) data-pw-guarded @endif data-pw-hero="{{ theme('hero_layout', 'design') }}" data-pw-columns="{{ theme('plan_columns', 'design') }}" data-pw-plans="{{ theme('art_plans', 'films') }}" @if(theme('art_front')) data-pw-front @endif @if(theme('art_door')) data-pw-door @endif @if($look['background']) data-pw-background @endif class="wh-v2 {{ (isset($sidebar) && $sidebar) ? 'hub-has-sidebar' : '' }} {{ $light || $mode ? '' : 'dark' }} w-full bg-background text-base min-h-screen flex flex-col antialiased {{ theme('motion', true) ? 'ag-motion' : '' }}"
    x-cloak
    x-data="{ theme: '{{ $light ? 'light' : 'dark' }}', isDark: {{ $light ? 'false' : 'true' }} }"
>
    {{-- Paywarr: the soft light behind every page. --}}
    <div class="ag-backdrop" aria-hidden="true"><span></span><span></span><span></span></div>
    {!! hook('body') !!}
    @include('layouts.shell')
    @include('parts.nav.studio')
    @livewireScriptConfig
    {!! hook('footer') !!}
</body>

</html>
