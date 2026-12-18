<div class="bn-page bn-entry is-wide">
    <form class="bn-tile" method="POST" wire:submit.prevent="submit" id="register">
        <h1>{{ __('auth.sign_up_title') }}</h1>
        @include('parts.auth.register')
    </form>
    <x-blocks />
</div>
