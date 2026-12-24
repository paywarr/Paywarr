@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($coming = array_values(array_filter($renewals, fn ($row) => $row['renews'])))
@if($renewals)
<section class="nv-sec is-lift" aria-labelledby="nv-services">
    <header><h2 id="nv-services">{{ __('services.services') }}</h2><a class="nv-go" href="{{ route('services') }}" wire:navigate>{{ __('dashboard.view_all') }}<x-ri-arrow-right-line aria-hidden="true" /></a></header>
    <div class="nv-rail {{ count($renewals) < 3 ? 'is-few' : '' }}">
        @foreach($renewals as $row)
        <a class="nv-card" data-nv-mine="{{ $loop->index }}" href="{{ $row['url'] }}" wire:navigate style="--nv-k: {{ $loop->index }}">
            <x-picture :src="$row['image']" :key="$row['product']" />
            <span class="nv-tx">
                <span class="nv-row"><h3>{{ $row['title'] }}</h3><span>{{ $row['days'] === null ? $row['status'] : trans_choice($o . 'in_days', $row['days'], ['count' => $row['days']]) }}</span></span>
                @if($row['progress'] !== null)<span class="nv-per" aria-hidden="true" style="--nv-p: {{ $row['progress'] * 100 }}%"><i></i></span>@endif
            </span>
        </a>
        @endforeach
    </div>
</section>
@endif
<div class="nv-hook">{!! hook('pages.dashboard.paywarr') !!}</div>
<div class="nv-sec nv-cols is-even">
    <section class="nv-pane" aria-labelledby="nv-coming">
        <header><h2 id="nv-coming">{{ __($o . 'renewals') }}</h2></header>
        @forelse($coming as $row)
        <a class="nv-li" href="{{ $row['url'] }}" wire:navigate><span><b>{{ $row['title'] }}</b><small>{{ __('services.renews_on') }} {{ $row['renews'] }}</small></span><span class="nv-amt">{{ $row['price'] }}</span></a>
        @empty
        <p class="nv-mut">{{ __($o . 'no_renewal') }}</p>
        @endforelse
    </section>
    <section class="nv-pane" aria-labelledby="nv-billing">
        <header><h2 id="nv-billing">{{ __($o . 'billing') }}</h2><a class="nv-go" href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.view_all') }}<x-ri-arrow-right-line aria-hidden="true" /></a></header>
        @forelse($billing as $row)
        <a class="nv-li is-bill" href="{{ $row['url'] }}" wire:navigate><span><b>{{ $row['items'][0] ?? $row['title'] }}</b><small>{{ $row['title'] }}, {{ $row['date'] }}</small></span><span class="nv-amt">{{ $row['total'] }}<span class="nv-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span></span></a>
        @empty
        <p class="nv-mut">{{ __($o . 'no_billing') }}</p>
        @endforelse
    </section>
</div>
<div class="nv-sec">@include('dashboard.account-summary')</div>
@if($support && $tickets)
<div class="nv-sec">@include('dashboard.tickets')</div>
@endif
