<x-frame kind="auth">
    <form class="pw-set-form" wire:submit="verify">
        <h1>{{ __('auth.verify_2fa') }}</h1>
        {{-- The last digit sends it, also when the phone or a password manager fills it in. --}}
        <x-form.input name="code" type="text" placeholder="000000" :label="__('account.input.two_factor_code')" wire:model="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" autofocus hideRequiredIndicator required class="pw-code"
            x-on:input="if (/^[0-9]{6}$/.test($event.target.value)) { $wire.set('code', $event.target.value, false); $wire.verify(); }" />
        <x-button.primary type="submit">{{ __('auth.verify') }}</x-button.primary>
    </form>
</x-frame>
