<x-frame kind="auth">
    <form wire:submit="submit" id="login" class="mr-form" aria-labelledby="mr-login">
        <h1 id="mr-login">{{ __('auth.sign_in_title') }}</h1>
        @include('parts.auth.login')
    </form>
</x-frame>
