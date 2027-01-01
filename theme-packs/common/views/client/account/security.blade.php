<x-frame kind="account">
    <section class="pw-set">
        <header><h2>{{ __('account.change_password') }}</h2><p>{{ __('Your other devices are logged out when you change it.') }}</p></header>
        <form class="pw-set-form" wire:submit="changePassword">
            <x-form.input name="current_password" type="password" placeholder="" :label="__('account.input.current_password')" autocomplete="current-password" wire:model="current_password" hideRequiredIndicator required />
            <x-form.input name="password" type="password" placeholder="" :label="__('account.input.new_password')" autocomplete="new-password" wire:model="password" hideRequiredIndicator required />
            <x-form.input name="password_confirmation" type="password" placeholder="" :label="__('account.input.confirm_password')" autocomplete="new-password" wire:model="password_confirmation" hideRequiredIndicator required />
            <x-button.primary type="submit" class="!w-fit">{{ __('account.change_password') }}</x-button.primary>
        </form>
    </section>
    <section class="pw-set">
        <header><h2>{{ __('account.two_factor_authentication') }}</h2><p>{{ __('account.two_factor_authentication_description') }}</p></header>
        <div>
            <div class="pw-set-row">
                <p class="pw-set-state" @if($twoFactorEnabled) data-on @endif>{{ $twoFactorEnabled ? __('On') : __('Off') }}</p>
                @if($twoFactorEnabled)
                <x-button.secondary class="!w-fit" x-on:click="$store.confirmation.confirm({
                    title: {{ Js::from(__('account.two_factor_authentication_disable')) }}, message: {{ Js::from(__('account.two_factor_authentication_disable_description')) }},
                    confirmText: {{ Js::from(__('account.confirm')) }}, cancelText: {{ Js::from(__('account.cancel')) }}, callback: () => $wire.disableTwoFactor() })">{{ __('account.two_factor_authentication_disable') }}</x-button.secondary>
                @else
                <x-button.primary class="!w-fit" wire:click="enableTwoFactor">{{ __('account.two_factor_authentication_enable') }}</x-button.primary>
                @endif
            </div>
            @if(!$twoFactorEnabled && $showEnableTwoFactor)
            <x-modal :title="__('account.two_factor_authentication_enable')" open="true">
                <p>{{ __('account.two_factor_authentication_enable_description') }}</p>
                <div class="pw-set-qr"><img src="{{ $twoFactorData['image'] }}" alt="{{ __('QR code for your authenticator app') }}" width="224" height="224"><p>{{ __('account.two_factor_authentication_secret') }}<br><code>{{ $twoFactorData['secret'] }}</code></p></div>
                <form class="pw-set-form" wire:submit.prevent="enableTwoFactor">
                    <x-form.input name="two_factor_code" type="text" placeholder="000000" :label="__('account.input.two_factor_code')" wire:model="twoFactorCode" inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code" hideRequiredIndicator required />
                    <x-button.primary type="submit">{{ __('account.two_factor_authentication_enable') }}</x-button.primary>
                </form>
                <x-slot name="closeTrigger"><button type="button" @click="document.location.reload()" aria-label="{{ __('Close') }}"><x-ri-close-fill class="size-6" /></button></x-slot>
            </x-modal>
            @endif
        </div>
    </section>
    {{-- Paymenter before 1.6.3 has no passkeys. --}}
    @isset($passkeys)
    <section class="pw-set" x-data="passkeyManager">
        <header><h2>{{ __('account.passkeys') }}</h2><p>{{ __('account.passkeys_description') }}</p></header>
        <div>
            @forelse($passkeys as $passkey)
            <div class="pw-set-row">
                <div><b>{{ $passkey->name }}</b><small>{{ __('account.passkey_added', ['date' => $passkey->created_at->diffForHumans()]) }}@if($passkey->last_used_at). {{ __('account.passkey_last_used', ['date' => $passkey->last_used_at->diffForHumans()]) }}@endif</small></div>
                <x-button.secondary type="button" class="!w-fit" x-on:click="removing = { id: '{{ $passkey->id }}', name: {{ Js::from($passkey->name) }} }">{{ __('account.remove_passkey') }}</x-button.secondary>
            </div>
            @empty
            <p class="pw-set-none">{{ __('account.no_passkeys') }}</p>
            @endforelse
            <p x-cloak x-show="!supported" class="pw-set-none">{{ __('account.passkeys_unsupported') }}</p>
            <p x-cloak x-show="error" x-text="error" role="alert" class="pw-set-wrong"></p>
            <div x-show="supported" class="pw-set-act"><x-button.secondary type="button" class="!w-fit" x-on:click="register" x-bind:disabled="loading">{{ __('account.add_passkey') }}</x-button.secondary></div>
        </div>
        <template x-teleport="body">
            <div class="fixed inset-0 z-30 flex items-center justify-center bg-black/50" role="dialog" aria-modal="true" aria-label="{{ __('account.remove_passkey') }}" x-cloak x-show="removing" x-trap.noscroll="removing" x-on:keydown.escape.window="removing = null">
                <form class="px-6 py-4 w-full mx-2 max-w-lg bg-background-secondary rounded shadow-lg pw-set-form" x-on:submit.prevent="submitRemove">
                    <h2 class="text-2xl font-semibold">{{ __('account.remove_passkey') }}</h2>
                    <p x-text="@js(__('account.remove_passkey_password')).replace(':name', removing?.name ?? '')"></p>
                    <x-form.input name="passkey_password" type="password" :label="__('general.input.password')" wire:model="passkey_password" hideRequiredIndicator required autocomplete="current-password" x-ref="removePassword" />
                    <div class="pw-set-act"><x-button.danger type="submit" class="!w-fit" x-bind:disabled="loading">{{ __('account.remove_passkey') }}</x-button.danger><x-button.secondary type="button" class="!w-fit" x-on:click="removing = null">{{ __('account.cancel') }}</x-button.secondary></div>
                </form>
            </div>
        </template>
    </section>
    @endisset
    <section class="pw-set">
        <header><h2>{{ __('Where you are signed in') }}</h2><p>{{ __('Log out a device you do not know, and change your password.') }}</p></header>
        <div>
            @foreach(Auth::user()->sessions as $session)
            <div class="pw-set-row">
                <div><b>{{ $session->formatted_device }}</b><small>{{ $session->ip_address }}, {{ $session->last_activity->diffForHumans() }}</small></div>
                @if($session->is_current_device)<p class="pw-set-state" data-on>{{ __('account.current_device') }}</p>@else
                <x-button.secondary class="!w-fit" :aria-label="__('Log out') . ': ' . $session->formatted_device" wire:click="logoutSession('{{ $session->id }}')">{{ __('Log out') }}</x-button.secondary>@endif
            </div>
            @endforeach
        </div>
    </section>
</x-frame>
