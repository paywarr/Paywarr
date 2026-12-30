<x-frame kind="auth">
    <form wire:submit="submit" id="login" aria-labelledby="em-login">
        <header><h1 id="em-login">{{ __('auth.sign_in_title') }}</h1><p class="em-mut">{{ config('app.name') }}</p></header>
        @include('parts.auth.login')
    </form>
</x-frame>
