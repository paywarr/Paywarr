@php(require base_path('themes/paywarr/data/texts.php'))
<div class="mc-sign">
    <div><h1>{{ __('auth.sign_up_title') }}</h1><p>{{ __('paywarr-theme::home.text') }}</p></div>
    <form method="POST" wire:submit.prevent="submit" id="register">@include('parts.auth.register')</form>
</div>
