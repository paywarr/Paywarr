<div class="cn-door">
    <x-scene class="cn-door-scene" :screen="3" />
    <div class="cn-door-panel">
        <h1>{{ __('auth.sign_in_title') }}</h1>
        <form wire:submit="submit" id="login">@include('parts.auth.login')</form>
    </div>
</div>
