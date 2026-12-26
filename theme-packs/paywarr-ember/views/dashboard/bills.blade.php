@php($o = 'paywarr-theme::overview.')
@php($billing = (require base_path('themes/paywarr/data/overview.php'))()['billing'])
<section aria-labelledby="em-billing">
    <header class="em-over"><h2 id="em-billing">{{ __($o . 'billing') }}</h2><a class="em-go" href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.view_all') }}</a></header>
    @if($billing)<ul class="em-rows">@foreach($billing as $row)<x-bill :row="$row" />@endforeach</ul>@else<p class="em-mut">{{ __($o . 'no_billing') }}</p>@endif
</section>
