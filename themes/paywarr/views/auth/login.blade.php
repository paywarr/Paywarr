<form
    class="hub-register hub-login flex flex-col gap-2"
    wire:submit="submit" id="login">
    <div class="hub-register-heading">
        <x-logo class="h-10" />
        <h1 class="text-2xl text-center mt-6">{{ __('auth.sign_in_title') }} </h1>
    </div>
    @include('parts.auth.login')
</form>
