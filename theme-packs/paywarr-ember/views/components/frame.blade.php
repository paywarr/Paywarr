@props(['kind' => 'page', 'title' => null, 'back' => null])
<div class="pw-frame {{ $kind === 'auth' ? 'em-auth' : 'pw-frame-page em-page' }}">
    @if($kind === 'auth')
    @php($door = (require base_path('themes/paywarr/data/picture.php'))('art_door'))
    <div class="em-card em-form">{{ $slot }}</div>
    <div class="em-side" aria-hidden="true">@if($door)<img src="{{ $door }}" alt="">@else<x-plate :name="config('app.name')" />@endif</div>
    @else
    @if($back)<a class="pw-back" href="{{ $back[0] }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ $back[1] }}</a>@endif
    <header class="em-head"><h1>{{ $title ?? __('navigation.account') }}</h1></header>
    @if($kind === 'account')
    <x-navigation.account-tabs />
    <div class="em-card pw-sets">{{ $slot }}</div>
    @else
    {{ $slot }}
    @endif
    @endif
</div>
