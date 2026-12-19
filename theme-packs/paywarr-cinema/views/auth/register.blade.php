<div class="cn-door">
    <x-scene class="cn-door-scene" :screen="3" />
    <div class="cn-door-panel is-wide">
        <h1>{{ __('auth.sign_up_title') }}</h1>
        <form method="POST" wire:submit.prevent="submit" id="register">@include('parts.auth.register')</form>
    </div>
</div>
