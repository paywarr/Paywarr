@props(['kind' => 'page', 'title' => null, 'back' => null])
<div class="pw-frame {{ $kind === 'auth' ? 'nv-auth' : 'pw-frame-page nv-page' }}">
    @if($kind === 'auth')
    @php($door = (require base_path('themes/paywarr/data/picture.php'))('art_door'))
    <div class="nv-pane nv-form">{{ $slot }}</div>
    @if($door)<img class="nv-photo" src="{{ $door }}" alt="" decoding="async">@endif
    @else
    @if($back)<a class="pw-back" href="{{ $back[0] }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ $back[1] }}</a>@endif
    <header class="nv-head"><h1>{{ $title ?? __('navigation.account') }}</h1></header>
    @if($kind === 'account')
    <x-navigation.account-tabs />
    <div class="nv-pane pw-sets">{{ $slot }}</div>
    @else
    {{ $slot }}
    @endif
    @endif
</div>
