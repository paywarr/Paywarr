<div class="sx-gate">
    <x-backdrop :still="6" />
    <section class="sx-gate-card is-wide">
        <p class="sx-brand-line">{{ config('app.name') }}</p>
        <h1>{{ __('auth.sign_up_title') }}</h1>
        <form method="POST" wire:submit.prevent="submit" id="register">@include('parts.auth.register')</form>
    </section>
</div>
