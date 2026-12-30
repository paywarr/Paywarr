@props(['kind' => 'page'])
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="pw-frame {{ $kind === 'auth' ? 'pd-door-page' : 'pw-frame-page pd-page' }}">
    @if($kind === 'auth')
    <section class="pd-card pd-form">{{ $slot }}</section>
    <p class="pd-soft">{{ __('paywarr-theme::overview.secure') }}</p>
    @else
    @if($kind === 'account')<x-navigation.account-tabs />@endif
    <div class="pd-card pd-native">{{ $slot }}</div>
    @endif
</div>
