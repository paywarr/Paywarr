<div class="cn-page cn-report">
    <div class="cn-row cn-self"><img src="{{ auth()->user()->avatar }}" alt=""><h1>{{ auth()->user()->name }}</h1></div>
    <x-navigation.account-tabs />
    @include('parts.account.profile')
</div>
