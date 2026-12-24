@php($rows = collect($invoices->items())->map((require base_path('themes/paywarr/data/records.php'))['invoice']))
@php($due = $rows->firstWhere('tone', 'warning'))
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="nv-wrap">
    <header class="nv-head"><div><h1 id="nv-invoices">{{ __('navigation.invoices') }}</h1></div></header>
    @if($due)
    <section class="nv-due" aria-label="{{ $due['title'] }}"><x-picture key="forest" :lazy="false" /><div><h2>{{ $due['total'] }}</h2><p>{{ __('paywarr-theme::overview.due_one', ['invoice' => $due['title'], 'amount' => $due['total'], 'when' => $due['due'] ?? '']) }}</p></div><a class="nv-btn is-main" href="{{ $due['url'] }}" wire:navigate>{{ __('paywarr-theme::overview.pay_now') }}</a></section>
    @endif
    @if($rows->isEmpty())
    <div class="nv-blank"><x-picture key="orbit" /><div><h2>{{ __('invoices.no_invoices') }}</h2></div></div>
    @else
    <ul class="nv-pane nv-rows" aria-labelledby="nv-invoices">
        @foreach($rows as $row)
        <li><a class="nv-li is-invoice" href="{{ $row['url'] }}" wire:navigate><span><b>{{ implode(', ', $row['items']) ?: $row['title'] }}</b><small>{{ $row['title'] }}, {{ $row['date'] }}</small></span><span class="nv-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><span class="nv-amt">{{ $row['total'] }}</span></a></li>
        @endforeach
    </ul>
    @endif
    {{ $invoices->links() }}
</div>
