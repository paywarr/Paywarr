@props(['kind' => 'page', 'title' => null, 'back' => null])
<div @class(['pw-frame cr-wrap cr-page', 'pw-frame-page' => $kind !== 'auth', 'cr-door' => $kind === 'auth'])>
    @if($kind === 'auth')
    @php($picture = (require base_path('themes/paywarr/data/picture.php'))('art_door'))
    @if($picture)<img class="cr-photo" src="{{ $picture }}" alt="" decoding="async">@endif
    <div class="cr-desk"><div class="cr-pane cr-form">{{ $slot }}</div></div>
    @else
    @if($back)<a class="pw-back" href="{{ $back[0] }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ $back[1] }}</a>@endif
    <header class="cr-page-h"><h1>{{ $title ?? __('navigation.account') }}</h1></header>
    @if($kind === 'account')
    <x-navigation.account-tabs />
    <div class="cr-pane pw-sets">{{ $slot }}</div>
    @else
    {{ $slot }}
    @endif
    @endif
</div>
