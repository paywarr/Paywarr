@php($discordOnly = app()->bound('wizarr.signInWith') && app('wizarr.signInWith') === 'discord')
@if(session()->has('url.intended') && !$errors->any())
<p class="text-sm text-base/80" role="status">{{ __('Sign in to go on to the page you opened.') }}</p>
@endif
@if($discordOnly)
@php(require base_path('themes/paywarr/data/texts.php'))
{!! hook('auth.login') !!}
<details class="pw-password-way" wire:ignore.self @if($errors->any()) open @endif>
<summary style="min-height:44px;display:flex;align-items:center;justify-content:center;cursor:pointer;text-decoration:underline;text-underline-offset:4px">{{ __('paywarr-theme::auth.with_password') }}</summary>
<div class="flex flex-col gap-2">
@endif
<x-form.input name="email" type="email" :label="__('general.input.email')"
    :placeholder="__('general.input.email_placeholder')" wire:model="email" hideRequiredIndicator required autocomplete="email webauthn" />
<x-form.input name="password" type="password" :label="__('general.input.password')"
    :placeholder="__('general.input.password_placeholder')" required hideRequiredIndicator wire:model="password" autocomplete="current-password" />
<div class="flex flex-row">
    <x-form.checkbox name="remember" :label="__('auth.remember_me')" wire:model="remember" />
    <a class="text-sm text-secondary-500 text-secondary underline ml-auto"
        href="{{ route('password.request') }}">
        {{ __('auth.forgot_password') }}
    </a>
</div>

<x-captcha :form="'login'" />

<x-button.primary class="w-full" type="submit">{{ __('auth.sign_in') }}</x-button.primary>

@if($discordOnly)
@includeWhen(Route::has('passkey.login'), 'parts.auth.passkey')
</div>
</details>
@else
{!! hook('auth.login') !!}
@endif

@if (config('settings.oauth_github') || config('settings.oauth_google') || config('settings.oauth_discord'))
<div class="flex flex-col items-center mt-4">
    <div class="my-5 flex items-center w-full">
        <span aria-hidden="true" class="h-0.5 grow rounded bg-neutral"></span>
        <span class="rounded-full px-3 py-1 text-xs font-medium text-base">
            {{ __('auth.or_sign_in_with') }}
        </span>
        <span aria-hidden="true" class="h-0.5 grow rounded bg-neutral"></span>
    </div>
    <div class="flex flex-row flex-wrap justify-center mt-2 gap-4">
        @foreach (['github', 'google', 'discord'] as $provider)
        @if (config('settings.oauth_' . $provider))
        <a href="{{ route('oauth.redirect', $provider) }}"
            class="flex items-center justify-center px-4 h-10 border border-neutral rounded-md text-primary-100">
            <img src="/assets/images/{{ $provider }}-dark.svg" alt="{{ $provider }}"
                class="size-5 mr-2 text-secondary">
            {{ __(ucfirst($provider)) }}
        </a>
        @endif
        @endforeach
    </div>
</div>
@endif
@if(!$discordOnly)
@includeWhen(Route::has('passkey.login'), 'parts.auth.passkey')
@endif
@if(app()->bound('wizarr.guestLocked') && app('wizarr.guestLocked'))
<div class="text-center rounded-md py-2 mt-6 text-sm">
    <a class="text-primary underline" href="{{ route('extensions.wizarr.shop-access') }}">Return to shop access</a>
</div>
@elseif(!config('settings.registration_disabled', false))
<div class="text-base text-center rounded-md py-2 mt-6 text-sm">
    {{ __('auth.dont_have_account') }}
    <a class="text-sm text-secondary-500 text-secondary underline" href="{{ route('register') }}"
        wire:navigate>
        {{ __('auth.sign_up') }}
    </a>
</div>
@endif
