<x-frame kind="auth">
    <form wire:submit="submit" id="login" aria-labelledby="nv-login">
        <h1 id="nv-login">{{ __('auth.sign_in_title') }}</h1>
        @include('parts.auth.login')
    </form>
</x-frame>
