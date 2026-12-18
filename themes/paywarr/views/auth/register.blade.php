{{-- Paywarr: copy of the default theme's register page with an "auth.register" hook added. --}}
<form method="POST"
    class="hub-register flex flex-col gap-2"
    wire:submit.prevent="submit" id="register">
    <div class="hub-register-heading">
        <x-logo class="h-10" />
        <span class="hub-kicker">{{ config('app.name') }}</span>
        <h1 class="text-2xl text-center mt-6">{{ __('auth.sign_up_title') }} </h1>
    </div>
    @include('parts.auth.register')
</form>
