<x-frame kind="auth">
    <form method="POST" wire:submit.prevent="submit" id="register" aria-labelledby="nv-register">
        <h1 id="nv-register">{{ __('auth.sign_up_title') }}</h1>
        <div class="nv-roomy">@include('parts.auth.register')</div>
    </form>
</x-frame>
