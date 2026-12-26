@php($rows = collect($invoices->items())->map((require base_path('themes/paywarr/data/records.php'))['invoice']))
@php($due = (require base_path('themes/paywarr/data/overview.php'))()['nextDue'])
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="nv-page">
    <header class="nv-head"><h1 id="nv-invoices">{{ __('paywarr-theme::overview.places.billing') }}</h1></header>
    <x-places-under key="billing" />
    @if($due)
    <section class="nv-due" aria-label="{{ $due['title'] }}"><div><b>{{ $due['total'] }}</b><p>{{ __('paywarr-theme::overview.due_one', ['invoice' => $due['title'], 'amount' => $due['total'], 'when' => $due['due'] ?? '']) }}</p></div><a class="nv-btn" href="{{ $due['url'] }}" wire:navigate>{{ __('paywarr-theme::overview.pay_now') }}</a></section>
    @endif
    @if($rows->isEmpty())
    <x-blank :title="__('invoices.no_invoices')" />
    @else
    <section class="nv-pane"><ul class="nv-rows" aria-labelledby="nv-invoices">@foreach($rows as $row)<x-bill :row="$row" />@endforeach</ul></section>
    @endif
    {{ $invoices->links() }}
</div>
