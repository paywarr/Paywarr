{{-- Sign in with a passkey: Paymenter's own (passkeyLogin in its app.js, its routes and its answer). Shown when Paymenter and the browser can.
    Inside the password way in a shop that signs in with Discord; under the other sign-ins when it has any. --}}
<div x-data="passkeyLogin" x-cloak x-show="supported" class="flex flex-col items-center mt-4">
    @if (!$discordOnly && !config('settings.oauth_github') && !config('settings.oauth_google') && !config('settings.oauth_discord'))
    <div class="my-5 flex items-center w-full">
        <span aria-hidden="true" class="h-0.5 grow rounded bg-neutral"></span>
        <span class="rounded-full px-3 py-1 text-xs font-medium text-base">
            {{ __('auth.or_sign_in_with') }}
        </span>
        <span aria-hidden="true" class="h-0.5 grow rounded bg-neutral"></span>
    </div>
    @endif
    <button type="button" x-on:click="signIn" x-bind:disabled="loading"
        class="flex items-center justify-center px-4 h-10 border border-neutral rounded-md text-primary-100 disabled:opacity-50">
        <x-ri-key-2-line class="size-5 mr-2" aria-hidden="true" />
        <span x-show="!loading">{{ __('auth.sign_in_with_passkey') }}</span>
        <span x-show="loading">{{ __('auth.passkey_signing_in') }}</span>
    </button>
    <p x-show="error" x-text="error" role="alert" class="mt-2 text-sm text-red-500"></p>
</div>
