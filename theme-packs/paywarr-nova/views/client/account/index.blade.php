<div class="nv-page">
    <header class="nv-head"><h1>{{ __('navigation.account') }}</h1><p>{{ auth()->user()->email }}</p></header>
    <x-navigation.account-tabs />
    <section class="nv-pane nv-fields">@include('parts.account.profile')</section>
</div>
