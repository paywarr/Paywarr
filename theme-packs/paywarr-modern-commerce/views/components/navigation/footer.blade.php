<footer class="mc-footer">
    <div>
        <strong>{{ config('app.name') }}</strong>
        <ul>
            <li><a href="{{ route('home') }}" wire:navigate>{{ __('navigation.home') }}</a></li>
            @auth
            <li><a href="{{ route('invoices') }}" wire:navigate>{{ __('navigation.invoices') }}</a></li>
            <li><a href="{{ route('tickets') }}" wire:navigate>{{ __('navigation.tickets') }}</a></li>
            @else
            <li><a href="{{ route('login') }}" wire:navigate>{{ __('navigation.login') }}</a></li>
            @endauth
        </ul>
        <p>{{ __('© :year :app_name. | All rights reserved.', ['year' => date('Y'), 'app_name' => config('app.name')]) }}<br><a href="https://paymenter.org" target="_blank" rel="noopener">{{ __('Powered by') }} Paymenter</a></p>
    </div>
</footer>
