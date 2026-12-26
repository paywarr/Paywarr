<div class="pd-page is-narrow">
    <header class="pd-head"><h1>{{ __('navigation.account') }}</h1></header>
    <x-navigation.account-tabs />
    <section class="pd-card pd-native" aria-label="{{ __('navigation.personal_details') }}">@include('parts.account.profile')</section>
</div>
