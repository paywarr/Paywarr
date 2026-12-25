{{-- What the member has paid, month by month: recorded payments only. --}}
@php($paid = (require base_path('themes/paywarr/data/payments.php'))())
@php($o = 'paywarr-theme::overview.')
<section class="cr-pane cr-mon" aria-labelledby="cr-paid">
    <div>
        <h2 class="cr-h" id="cr-paid">{{ __($o . 'paid') }}</h2>
        @if($paid)<p class="cr-read"><span class="cr-num cr-big">{{ $paid['total'] }}</span></p><p class="cr-soft">{{ __($o . 'paid_year') }}</p>@else<p class="cr-soft">{{ __($o . 'none_paid') }}</p>@endif
        <a class="cr-link" href="{{ route('invoices') }}" wire:navigate>{{ __('navigation.invoices') }}</a>
    </div>
    @if($paid)<x-graph :points="array_map(fn ($month) => [$month['amount'], $month['name'] . ': ' . $month['text']], array_values($paid['months']))" :from="collect($paid['months'])->value('name')" :label="__($o . 'paid')" />@endif
</section>
