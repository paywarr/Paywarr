<x-frame kind="auth">
    <form id="register" class="is-wide" method="POST" wire:submit.prevent="submit" aria-labelledby="pd-register">
        <h1 id="pd-register">{{ __('auth.sign_up_title') }}</h1>
        @include('parts.auth.register')
    </form>
</x-frame>
