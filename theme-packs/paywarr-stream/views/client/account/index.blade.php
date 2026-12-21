<div class="sx-plain is-narrow">
    <header class="sx-profile"><img src="{{ auth()->user()->avatar }}" alt=""><div><p class="sx-eyebrow">{{ __('navigation.account') }}</p><h1>{{ auth()->user()->name }}</h1></div></header>
    <x-navigation.account-tabs />
    <section class="sx-panel">@include('parts.account.profile')</section>
</div>
