<div class="cr-wrap cr-page cr-slim">
    <header class="cr-page-h cr-who-h">
        <img class="cr-thumb" src="{{ auth()->user()->avatar }}" alt="" width="56" height="56">
        <div><h1>{{ __('navigation.account') }}</h1><p>{{ auth()->user()->email }}</p></div>
    </header>
    <x-navigation.account-tabs />
    <section class="cr-pane cr-pad cr-fields">@include('parts.account.profile')</section>
</div>
