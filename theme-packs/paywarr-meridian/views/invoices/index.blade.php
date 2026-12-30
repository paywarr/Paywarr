@php($o = 'paywarr-theme::overview.')
@php($record = (require base_path('themes/paywarr/data/records.php'))['invoice'])
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($coming = collect($renewals)->filter(fn ($row) => $row['renews'] && $row['days'] !== null))
<div class="mr-page">
    <header class="mr-head is-row">
        <div><h1 id="mr-invoices">{{ __($o . 'places.billing') }}</h1><p>{{ $nextDue ? __($o . 'due_one', ['invoice' => $nextDue['title'], 'amount' => $nextDue['total'], 'when' => $nextDue['due'] ?? '']) : __($o . 'all_settled') }}</p></div>
        @if($nextDue)<a class="mr-button" href="{{ $nextDue['url'] }}" wire:navigate>{{ __($o . 'pay_now') }}</a>@endif
    </header>
    <x-places-under key="billing" />
    @if($invoices->isEmpty())
    <x-blank :title="__('invoices.no_invoices')" :text="__($o . 'no_billing')" />
    @else
    <div class="mr-split">
        <ul @class(['mr-list', 'mr-split-main' => $coming->isNotEmpty()]) aria-labelledby="mr-invoices">
            @foreach($invoices as $invoice)
            @php($row = $record($invoice))
            <li><a href="{{ $row['url'] }}" wire:navigate>
                <span class="mr-list-title"><strong>{{ implode(', ', $row['items']) ?: $row['title'] }}</strong><small>{{ $row['title'] }}, {{ $row['date'] }}</small></span>
                <span class="mr-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span>
                <span class="mr-list-amount">{{ $row['total'] }}</span>
            </a></li>
            @endforeach
        </ul>
        @if($coming->isNotEmpty())
        <aside aria-labelledby="mr-coming">
            <h2 id="mr-coming">{{ __($o . 'renewals') }}</h2>
            <ul class="mr-coming">@foreach($coming as $row)<li><x-ring :percent="100 * (1 - ($row['progress'] ?? 0))" /><span><a href="{{ $row['url'] }}" wire:navigate>{{ $row['title'] }}</a><small>{{ $row['renews'] }}</small></span><b>{{ $row['price'] }}</b></li>@endforeach</ul>
        </aside>
        @endif
    </div>
    @endif
    {{ $invoices->links() }}
</div>
