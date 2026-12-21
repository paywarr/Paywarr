<div class="sx-gate">
    <x-backdrop :still="4" />
    <section class="sx-gate-card">
        <p class="sx-brand-line">{{ config('app.name') }}</p>
        <h1>{{ __('auth.sign_in_title') }}</h1>
        <form wire:submit="submit" id="login">@include('parts.auth.login')</form>
    </section>
</div>
