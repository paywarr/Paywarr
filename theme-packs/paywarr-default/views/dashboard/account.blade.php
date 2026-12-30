@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))(4)))
@php($talk = $support ? (require base_path('themes/paywarr/data/talk.php'))(1) : null)
<div class="pd-two is-even">
    <section class="pd-card" aria-labelledby="pd-bills">
        <header class="pd-ch"><h2 id="pd-bills">{{ __($o . 'billing') }}</h2><a class="pd-link" href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.view_all') }}</a></header>
        <ul class="pd-rows">
            @forelse($billing as $row)
            <li><a class="pd-row-link" href="{{ $row['url'] }}" wire:navigate><span class="pd-grow"><b>{{ $row['items'][0] ?? $row['title'] }}</b><small>{{ $row['date'] }}, {{ $row['status'] }}</small></span><b class="pd-nr">{{ $row['total'] }}</b></a></li>
            @empty
            <li class="pd-soft">{{ __($o . 'no_billing') }}</li>
            @endforelse
        </ul>
    </section>
    @if($support)
    <section class="pd-card" aria-labelledby="pd-support">
        <header class="pd-ch"><h2 id="pd-support">{{ __($o . 'places.support') }}</h2><a class="pd-link" href="{{ route('tickets') }}" wire:navigate>{{ __('dashboard.view_all') }}</a></header>
        @if($talk)
        <a class="pd-talk-last" href="{{ $talk['url'] }}" wire:navigate><b>{{ $talk['title'] }}</b>@foreach($talk['messages'] as $message)<span>{{ $message['text'] }}</span><small>{{ $message['name'] }}, {{ $message['when'] }}</small>@endforeach</a>
        @else
        <p class="pd-soft">{{ __($o . 'answers') }}</p>
        <a class="pd-btn is-flat" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a>
        @endif
    </section>
    @endif
</div>
