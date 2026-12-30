@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($talk = (require base_path('themes/paywarr/data/talk.php'))())
@include('media.board')
@include('dashboard.account-summary')
{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.main') !!}<div class="mr-hook">{!! hook('pages.dashboard.paywarr') !!}</div>{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.end') !!}
<div class="mr-dashboard">
    <section class="mr-panel mr-rise" style="--i: 2" aria-labelledby="mr-billing">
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
    @if($talk)
    <section class="mr-panel mr-rise" style="--i: 3" aria-labelledby="mr-talk">
        <header class="mr-panel-head"><h2 id="mr-talk">{{ $talk['title'] }}</h2></header>
        <div class="mr-said">@foreach($talk['messages'] as $message)<p @class(['is-mine' => $message['mine']])><small>{{ $message['name'] }}, {{ $message['when'] }}</small>{{ $message['text'] }}</p>@endforeach</div>
        <a class="mr-button is-small is-ghost" href="{{ $talk['url'] }}" wire:navigate>{{ __('ticket.reply') }}</a>
    </section>
    @endif
</div>
