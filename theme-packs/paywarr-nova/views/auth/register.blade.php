<x-frame kind="auth">
    <form method="POST" wire:submit.prevent="submit" id="register" class="is-wide" aria-labelledby="nv-register">
        <h1 id="nv-register">{{ __('auth.sign_up_title') }}</h1>
        @include('parts.auth.register')
    </form>
</x-frame>
