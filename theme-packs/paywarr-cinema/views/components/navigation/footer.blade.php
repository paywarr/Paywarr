<footer class="cn-credits">
    <p class="cn-credits-name">{{ config('app.name') }}</p>
    <p>{{ __('© :year :app_name. | All rights reserved.', ['year' => date('Y'), 'app_name' => config('app.name')]) }}</p>
    <p><a href="https://paymenter.org" target="_blank" rel="noopener">{{ __('Powered by') }} Paymenter</a></p>
</footer>
