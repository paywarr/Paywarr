@php($rows = collect($invoices->items())->map((require base_path('themes/paywarr/data/records.php'))['invoice']))
@php($due = $rows->firstWhere('tone', 'warning'))
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="em-page">
    <header class="em-head"><h1 id="em-invoices">{{ __('paywarr-theme::overview.places.billing') }}</h1></header>
    <x-places-under key="billing" />
    @if($due)
    <section class="em-card em-due" aria-label="{{ $due['title'] }}"><p class="em-price"><b>{{ $due['total'] }}</b></p><p>{{ __('paywarr-theme::overview.due_one', ['invoice' => $due['title'], 'amount' => $due['total'], 'when' => $due['due'] ?? '']) }}</p><a class="em-btn" href="{{ $due['url'] }}" wire:navigate>{{ __('paywarr-theme::overview.pay_now') }}</a></section>
    @endif
    @if($rows->isEmpty())
    <x-blank :title="__('invoices.no_invoices')" />
    @else
    <div class="em-card"><ul class="em-rows" aria-labelledby="em-invoices">@foreach($rows as $row)<x-bill :row="$row" />@endforeach</ul></div>
    @endif
    {{ $invoices->links() }}
</div>
