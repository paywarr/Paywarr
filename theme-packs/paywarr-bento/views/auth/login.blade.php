<div class="bn-page bn-entry">
    <form class="bn-tile" wire:submit="submit" id="login">
        <h1>{{ __('auth.sign_in_title') }}</h1>
        @include('parts.auth.login')
    </form>
    <x-blocks />
</div>
