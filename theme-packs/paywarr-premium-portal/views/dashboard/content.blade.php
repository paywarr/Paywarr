<div class="portal-columns">
    <div class="portal-membership">
        {!! hook('pages.dashboard.paywarr') !!}
    </div>
    <aside class="portal-account" aria-label="{{ __('navigation.account') }}">
        @include('dashboard.account-summary')
        @include('dashboard.account-details')
    </aside>
</div>
