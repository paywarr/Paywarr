<x-frame kind="auth">
    <h1 id="cr-register">{{ __('auth.sign_up_title') }}</h1>
    <form wire:submit.prevent="submit" method="POST" id="register" class="cr-pairs" aria-labelledby="cr-register">
        @include('parts.auth.register')
    </form>
</x-frame>
