<div class="cn-dashboard">
    @include('dashboard.account-summary')
    {!! hook('pages.dashboard.paywarr') !!}
    @include('dashboard.account-details')
</div>
