<div class="pp-page is-narrow">
    <header class="pp-head"><h1>{{ __('navigation.account') }}</h1></header>
    <x-membership-card :name="auth()->user()->name" :number="auth()->id()" :since="auth()->user()->created_at?->format('Y')" />
    <div class="pp-sheet pp-fields">@include('parts.account.profile')</div>
</div>
