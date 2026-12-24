<x-frame kind="auth">
    <form method="POST" wire:submit.prevent="submit" id="register" class="em-wide" aria-labelledby="em-register">
        <header><h1 id="em-register">{{ __('auth.sign_up_title') }}</h1><p class="em-mut">{{ config('app.name') }}</p></header>
        @include('parts.auth.register')
    </form>
</x-frame>
