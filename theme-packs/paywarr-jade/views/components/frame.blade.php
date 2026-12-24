@props(['kind' => 'page'])
<div class="pw-frame {{ $kind === 'auth' ? 'jd-page' : 'pw-frame-page jd-page is-narrow' }}">
    @if($kind === 'auth')
    @php($door = (require base_path('themes/paywarr/data/picture.php'))('art_door'))
    {{-- Two halves of a door with light in the gap: the shop, and the way in. --}}
    <div class="jd-gate">
        <div class="jd-plate jd-leaf" @if(!$door) aria-hidden="true" @endif>@if($door)<img class="jd-photo" src="{{ $door }}" alt="" decoding="async">@else<x-mark /><p>{{ config('app.name') }}</p>@endif</div>
        <i class="jd-gap" aria-hidden="true"></i>
        <div class="jd-plate jd-form">{{ $slot }}</div>
    </div>
    @else
    @if($kind === 'account')<header class="jd-head"><p class="jd-h1">{{ __('navigation.account') }}</p></header><x-navigation.account-tabs />@endif
    <div class="jd-native {{ $kind === 'account' ? 'jd-account' : '' }}">{{ $slot }}</div>
    @endif
</div>
