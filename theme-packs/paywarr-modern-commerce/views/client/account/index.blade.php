<div class="mc-page">
    <x-navigation.account-tabs />
    <div class="mc-case-new"><div><h1>{{ __('navigation.account') }}</h1><p>{{ auth()->user()->email }}</p></div><div>@include('parts.account.profile')</div></div>
</div>
