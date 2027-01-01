<x-frame kind="auth">
    <form class="pw-set-form" wire:submit.prevent="submit" id="verify-email">
        <h1>{{ __('auth.verification.notice') }}</h1>
        <p>{{ __('auth.verification.check_your_email') }}</p>
        <p><b>{{ Auth::user()?->email }}</b></p>
        <p>{{ __('auth.verification.not_received') }}</p>
        @error('code')<p class="pw-set-wrong" role="alert">{{ $message }}</p>@enderror
        <x-captcha :form="'verify-email'" />
        <x-button.primary type="submit">{{ __('auth.verification.request_another') }}</x-button.primary>
    </form>
</x-frame>
