@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@include('media.board')
@include('dashboard.account-summary')
<div class="mr-hook">{!! hook('pages.dashboard.paywarr') !!}</div>
<div class="mr-dashboard">
    <section class="mr-panel mr-rise" style="--i: 2" aria-labelledby="mr-renewals">
        <header class="mr-panel-head"><h2 id="mr-renewals">{{ __($o . 'renewals') }}</h2><a class="mr-text-link" href="{{ route('services') }}" wire:navigate>{{ __('dashboard.view_all') }}</a></header>
        @forelse($renewals as $row)
        <a class="mr-renewal" href="{{ $row['url'] }}" wire:navigate>
            <span class="mr-renewal-name"><strong>{{ $row['title'] }}</strong><span class="mr-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span></span>
            <span class="mr-renewal-price">{{ $row['price'] }} <small>{{ $row['period'] }}</small></span>
            @if($row['progress'] !== null)
            <span class="mr-meter" role="presentation"><span style="--p: {{ $row['progress'] }}"></span></span>
            @endif
            <span class="mr-renewal-when">@if($row['renews']){{ __('services.renews_on') }} {{ $row['renews'] }} · {{ trans_choice($o . 'in_days', $row['days'] ?? 0, ['count' => $row['days'] ?? 0]) }}@endif</span>
        </a>
        @empty
        <div class="mr-empty"><p>{{ __($o . 'no_services') }}</p><a class="mr-button is-small" href="{{ url('/') }}#subscriptions">{{ __($o . 'explore') }}</a></div>
        @endforelse
    </section>
    <section class="mr-panel mr-rise" style="--i: 3" aria-labelledby="mr-billing">
        <header class="mr-panel-head"><h2 id="mr-billing">{{ __($o . 'billing') }}</h2><a class="mr-text-link" href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.view_all') }}</a></header>
        @if($billing)
        <ol class="mr-timeline">
            @foreach($billing as $row)
            <li data-tone="{{ $row['tone'] }}"><a href="{{ $row['url'] }}" wire:navigate>
                <span><strong>{{ $row['title'] }}</strong><small>{{ $row['date'] }}@if($row['items']) · {{ $row['items'][0] }}@endif</small></span>
                <span class="mr-timeline-amount">{{ $row['total'] }}<small class="mr-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</small></span>
            </a></li>
            @endforeach
        </ol>
        @else
        <div class="mr-empty"><p>{{ __($o . 'no_billing') }}</p></div>
        @endif
    </section>
</div>
@if($support && $tickets)
<div class="mr-hook">@include('dashboard.tickets')</div>
@endif
