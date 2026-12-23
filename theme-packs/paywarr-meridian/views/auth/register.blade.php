<x-frame kind="auth">
    <form method="POST" wire:submit.prevent="submit" id="register" class="mr-form is-wide" aria-labelledby="mr-register">
        <h1 id="mr-register">{{ __('auth.sign_up_title') }}</h1>
        @include('parts.auth.register')
    </form>
</x-frame>
