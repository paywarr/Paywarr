<x-frame kind="auth">
    <form method="POST" wire:submit.prevent="submit" id="register" class="pp-form is-wide">
        <h1>{{ __('auth.sign_up_title') }}</h1>
        @include('parts.auth.register')
    </form>
</x-frame>
