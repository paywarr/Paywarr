<div class="jd-page is-narrow">
    <header class="jd-me"><img class="jd-thumb" src="{{ auth()->user()->avatar }}" alt="" width="64" height="64"><div><h1>{{ __('navigation.account') }}</h1><p>{{ auth()->user()->email }}</p></div></header>
    <x-navigation.account-tabs />
    <section class="jd-plate jd-pad jd-fields">@include('parts.account.profile')</section>
</div>
