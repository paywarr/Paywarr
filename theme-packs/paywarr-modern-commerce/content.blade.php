<div class="commerce-account">
    @include('dashboard.account-summary')
    @include('dashboard.account-details')
</div>
<div class="commerce-membership">
    {!! hook('pages.dashboard.paywarr') !!}
</div>
