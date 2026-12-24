@props(['kind' => 'page'])
<div class="pw-frame {{ $kind === 'auth' ? 'em-auth' : 'pw-frame-page em-page is-narrow' }}">
    @if($kind === 'auth')
    @php($door = (require base_path('themes/paywarr/data/picture.php'))('art_door'))
    <div class="em-card em-form">{{ $slot }}</div>
    <div class="em-side" aria-hidden="true">@if($door)<img src="{{ $door }}" alt="">@else<x-plate :name="config('app.name')" />@endif</div>
    @else
    @if($kind === 'account')<header class="em-head"><p class="em-h1">{{ __('navigation.account') }}</p></header><x-navigation.account-tabs />@endif
    <div class="em-native {{ $kind === 'account' ? 'em-account' : '' }}">{{ $slot }}</div>
    @endif
</div>
