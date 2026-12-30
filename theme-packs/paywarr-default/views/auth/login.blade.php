<x-frame kind="auth">
    <form id="login" wire:submit="submit" aria-labelledby="pd-login">
        <h1 id="pd-login">{{ __('auth.sign_in_title') }}</h1>
        @include('parts.auth.login')
    </form>
</x-frame>
