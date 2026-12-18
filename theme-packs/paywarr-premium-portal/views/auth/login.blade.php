<x-frame kind="auth">
    <form wire:submit="submit" id="login" class="pp-form">
        <h1>{{ __('auth.sign_in_title') }}</h1>
        @include('parts.auth.login')
    </form>
</x-frame>
