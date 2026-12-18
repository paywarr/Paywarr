@php(require base_path('themes/paywarr/data/texts.php'))
<div class="mc-sign">
    <div><h1>{{ __('auth.sign_in_title') }}</h1><p>{{ __('paywarr-theme::home.member_text') }}</p></div>
    <form wire:submit="submit" id="login">@include('parts.auth.login')</form>
</div>
