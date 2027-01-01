{{-- How one customer watches. Who they are, what they pay and the rest follow in the page's own sections. --}}
@php
    use Paymenter\Extensions\Others\PaywarrStats\Admin\Pages\StatsCustomers;
    use Paymenter\Extensions\Servers\Paywarr\Admin\Report;
    $time = StatsCustomers::duration(...);
@endphp
<div class="pw-in">
    <div class="i-bar">{{ Report::part('period', ['periods' => $periods, 'chosen' => $days, 'call' => 'period']) }}</div>
    <section class="i-card i-stage">
        {{ Report::part('chart', ['chart' => $chart, 'label' => __('Watch time'), 'head' => [__('When'), __('This period'), __('The period before')]]) }}
        <div class="i-foot" style="border-top:1px solid var(--i-line);padding-block:1.2rem"><dl class="i-facts" style="width:100%;grid-template-columns:repeat(auto-fit,minmax(15rem,1fr))">
            <div><dt>{{ __('Watch time, 30 days') }}</dt><dd>{{ $time($c['ms_30']) }}<small>{{ __('before: :value', ['value' => $time($c['ms_before'])]) }}</small></dd></div>
            <div><dt>{{ __('Plays, 30 days') }}</dt><dd>{{ $c['plays_30'] }}<small>{{ __('before: :value', ['value' => $c['plays_before']]) }}</small></dd></div>
            <div><dt>{{ __('Last watched') }}</dt><dd>{{ StatsCustomers::ago($c['last']) }}</dd></div>
            <div><dt>{{ __('Movies and episodes, 60 days') }}</dt><dd>{{ __(':movies movies, :episodes episodes', ['movies' => $c['movies'], 'episodes' => $c['episodes']]) }}</dd></div>
            <div><dt>{{ __('Watches on') }}</dt><dd>{{ implode(', ', $c['servers_watched']) ?: '—' }}</dd></div>
            <div><dt>{{ __('Genres') }}</dt><dd>{{ implode(', ', array_keys($c['genres'])) ?: '—' }}</dd></div>
        </dl></div>
    </section>
</div>
