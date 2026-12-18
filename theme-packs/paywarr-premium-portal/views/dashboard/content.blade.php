<div class="pp-dashboard">
    <div class="pp-dashboard-main">{!! hook('pages.dashboard.paywarr') !!}</div>
    <aside class="pp-dashboard-side" aria-label="{{ __('navigation.account') }}">
        <x-membership-card :name="$user->name" :number="$user->id" :since="$user->created_at?->format('Y')" />
        @include('dashboard.account-summary')
        @include('dashboard.account-details')
    </aside>
</div>
