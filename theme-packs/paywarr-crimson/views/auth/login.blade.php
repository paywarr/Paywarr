<x-frame kind="auth">
    <h1 id="cr-login">{{ __('auth.sign_in_title') }}</h1>
    <form wire:submit="submit" id="login" aria-labelledby="cr-login">
        @include('parts.auth.login')
    </form>
</x-frame>
