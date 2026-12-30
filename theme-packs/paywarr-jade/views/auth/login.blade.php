<x-frame kind="auth">
    <form wire:submit="submit" id="login" aria-labelledby="jd-login">
        <h1 id="jd-login">{{ __('auth.sign_in_title') }}</h1>
        @include('parts.auth.login')
    </form>
</x-frame>
