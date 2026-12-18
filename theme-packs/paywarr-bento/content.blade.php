<div class="bento-board">
    <div class="bento-summary">
        @include('dashboard.account-summary')
    </div>
    <div class="bento-membership">
        {!! hook('pages.dashboard.paywarr') !!}
    </div>
    <div class="bento-details">
        @include('dashboard.account-details')
    </div>
</div>
