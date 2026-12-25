@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($coming = array_values(array_filter($renewals, fn ($row) => $row['renews'])))
@php($now = $coming[0] ?? $renewals[0] ?? null)
{{-- media/more puts the title to go on with, and what plays, here once the servers have answered. Until then, and without one, the renewal stands. --}}
@php($media = (require base_path('themes/paywarr/data/media.php'))())
<div class="em-cols">
    <div class="em-col">
        @if($media['later'])<div id="em-hot">@endif
        @if($now)
        <section class="em-card em-now" aria-labelledby="em-now">
            <div class="em-id"><x-mark :name="$now['title']" :src="$now['image']" :key="$now['product']" /><div><h2 id="em-now">{{ $now['title'] }}</h2><small>{{ $now['price'] }} {{ $now['period'] }}</small></div></div>
            @if($now['days'] !== null)<p class="em-left"><b>{{ $now['days'] }}</b><small>{{ trans_choice($o . 'days', $now['days']) }}</small></p>@else<p class="em-st" data-tone="{{ $now['tone'] }}">{{ $now['status'] }}</p>@endif
            @if($now['progress'] !== null)<x-days :days="$now['days']" :progress="$now['progress']" />@endif
            <p class="em-foot-row"><span class="em-mut">@if($now['renews']){{ __('services.renews_on') }} {{ $now['renews'] }}@endif</span><a class="em-btn is-quiet" href="{{ $now['url'] }}" wire:navigate>{{ __('Manage') }}<span class="sr-only"> {{ $now['title'] }}</span></a></p>
        </section>
        @endif
        @if($media['later'])</div>@endif
        @include('media.board', ['around' => true])
        <div class="em-hook">{!! hook('pages.dashboard.paywarr') !!}</div>
    </div>
    <aside class="em-col">
        @if($media['later'])
        <div class="em-slot" id="em-live"></div>
        @if($now && $now['progress'] !== null)
        <section class="em-card em-plan-bar" aria-labelledby="em-plan-bar">
            <h2 id="em-plan-bar"><a href="{{ $now['url'] }}" wire:navigate>{{ $now['title'] }}</a></h2>
            <x-days :days="$now['days']" :progress="$now['progress']" />
            <p class="em-foot-row"><span class="em-mut">{{ __('services.renews_on') }} {{ $now['renews'] }}</span><b>{{ $now['price'] }}</b></p>
        </section>
        @endif
        <div class="em-slot" id="em-week"></div>
        <div class="em-slot" id="em-asked"></div>
        @endif
        <section class="em-card" aria-labelledby="em-next">
            <header><h2 id="em-next">{{ __($o . 'renewals') }}</h2></header>
            @if($coming)
            <ol class="em-next">
                @foreach($coming as $row)
                <li><span class="em-date" aria-hidden="true"><b>{{ $row['days'] }}</b><small>{{ trans_choice($o . 'days', $row['days']) }}</small></span><a href="{{ $row['url'] }}" wire:navigate><b>{{ $row['title'] }}</b><small>{{ $row['renews'] }}</small></a><b>{{ $row['price'] }}</b></li>
                @endforeach
            </ol>
            @else
            <p class="em-mut">{{ __($o . 'no_renewal') }}</p>
            @endif
        </section>
        <section class="em-card">@include('dashboard.account-summary')</section>
        @if($support && $tickets)@include('dashboard.tickets')@endif
    </aside>
</div>
@if($renewals)
<section class="em-sec" aria-labelledby="em-mine">
    <header><h2 id="em-mine">{{ __('services.services') }}</h2><a class="em-go" href="{{ route('services') }}" wire:navigate>{{ __('dashboard.view_all') }}</a></header>
    <div class="em-subs">
        @foreach($renewals as $row)<x-pass :row="$row" style="--em-k: {{ $loop->index }}" />@endforeach
        <a class="em-card em-add" href="{{ route('home') }}#subscriptions" wire:navigate><x-ri-add-line aria-hidden="true" />{{ __($o . 'explore') }}</a>
    </div>
</section>
@endif
<section class="em-card em-sec" aria-labelledby="em-billing">
    <header><h2 id="em-billing">{{ __($o . 'billing') }}</h2><a class="em-go" href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.view_all') }}</a></header>
    @if($billing)<ul class="em-rows">@foreach($billing as $row)<x-bill :row="$row" />@endforeach</ul>@else<p class="em-mut">{{ __($o . 'no_billing') }}</p>@endif
</section>
