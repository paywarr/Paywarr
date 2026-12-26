<footer class="pd-foot">
    <span>{{ __('© :year :app_name. | All rights reserved.', ['year' => date('Y'), 'app_name' => config('app.name')]) }}</span>
    @if(config('settings.tos'))<a href="{{ config('settings.tos') }}" target="_blank" rel="noopener">{{ __('product.tos_link') }}</a>@endif
    <a href="https://paymenter.org" target="_blank" rel="noopener">{{ __('Powered by') }} Paymenter</a>
</footer>
