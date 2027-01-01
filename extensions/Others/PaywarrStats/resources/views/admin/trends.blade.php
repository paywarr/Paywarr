{{-- Everyone's viewing, who watches less and more, and subscriptions by month. The heading is the conclusion (StatsPage::said). --}}
@php
    use Paymenter\Extensions\Others\PaywarrStats\Admin\Pages\StatsCustomers;
    use Paymenter\Extensions\Others\PaywarrStats\Admin\Pages\StatsTrends;
    use Paymenter\Extensions\Servers\Paywarr\Admin\Report;
    $link = fn (array $row) => StatsCustomers::getUrl(['customer' => $row['id']]);
    $notCompared = __('Can\'t compare: not all plays of the 30 days before could be read');
@endphp
<div class="pw-in">
    <div class="i-bar">{{ Report::part('period', ['periods' => $periods, 'chosen' => $days, 'call' => 'period']) }}</div>

    <section class="i-card i-stage">
        {{ Report::part('tabs', ['tabs' => $tabs, 'chosen' => $figure, 'call' => 'show', 'label' => __('Figure')]) }}
        {{ Report::part('chart', ['chart' => $chart, 'label' => $name, 'head' => [__('When'), __('This period'), __('The period before')]]) }}
        <div class="i-foot"><p class="i-soft">{{ $means }}</p></div>
    </section>

    <section class="i-card"><dl class="i-facts">
        <div><dt>{{ __('Paying customers') }}</dt><dd>{{ $t['paying'] }}</dd></div>
        <div><dt>{{ __('Watched in 30 days') }}</dt><dd>{{ __(':count of :all', ['count' => $t['watching'], 'all' => $t['paying']]) }}</dd></div>
        <div><dt>{{ __('Nothing in 14 days') }}</dt><dd>{{ $t['idle_14'] }}</dd></div>
        <div><dt>{{ __('Watching half or less than before') }}</dt><dd>{{ $t['compared'] ? $t['less_count'] : '—' }}</dd></div>
    </dl></section>

    <div class="i-two">
        <div class="i-col">
        <section class="i-card">
            <h2>{{ __('Watching less') }}</h2>
            <p class="i-soft">{{ __('Paying customers who watched an hour or more in the 30 days before, and half or less in the last 30. They may be about to stop.') }}</p>
            @if (!$t['compared'])<p>{{ $notCompared }}</p>
            @elseif (!$t['less'])<p>{{ __('Nobody: everyone watches about as much as before') }}</p>
            @else
                <div class="i-scroll" tabindex="0" role="region" aria-label="{{ __('Watching less') }}"><table><thead><tr><th scope="col">{{ __('Customer') }}</th><th scope="col" class="is-wide">{{ __('8 weeks') }}</th><th scope="col" class="is-n">{{ __('Before') }}</th><th scope="col" class="is-n">{{ __('Now') }}</th><th scope="col" class="is-n">{{ __('Last watched') }}</th></tr></thead>
                    <tbody>@foreach ($t['less'] as $row)@php $less = StatsTrends::lessRow($row); @endphp<tr class="is-less"><td><a href="{{ $less['url'] }}" wire:navigate>{{ $less['name'] }}</a></td><td class="is-wide"><svg class="i-spark" viewBox="0 0 {{ $less['n'] }} 100" preserveAspectRatio="none" aria-hidden="true"><path d="{{ $less['line'] }}"/></svg></td><td class="is-n">{{ $less['before'] }}</td><td class="is-n"><b>{{ $less['now'] }}</b></td><td class="is-n">{{ $less['last'] }}</td></tr>@endforeach</tbody></table></div>
                @if ($t['less_count'] > count($t['less']))<a class="i-go" href="{{ StatsCustomers::getUrl(['tableFilters' => ['watching' => ['value' => 'less']]]) }}" wire:navigate>{{ __('See all :count', ['count' => $t['less_count']]) }}</a>@endif
            @endif
        </section>
        <section class="i-card">
            <h2>{{ $net }}</h2>
            <p class="i-soft">{{ __('Subscriptions that began and that were cancelled, by month') }}</p>
            {{ Report::part('chart', ['chart' => $months, 'label' => __('Subscriptions by month'), 'head' => [__('Month'), __('New'), __('Cancelled')], 'small' => true]) }}
        </section>
        </div>
        <div class="i-col">
        <section class="i-card">
            <h2>{{ __('Top viewers') }}</h2>
            <p class="i-soft">{{ __('Watch time, last 30 days') }}</p>
            @if ($t['top'])
                <ul class="i-meters">@foreach ($t['top'] as $row)<li><p><a href="{{ $link($row) }}" wire:navigate>{{ $row['name'] }}</a><span>{{ StatsTrends::duration($row['ms_30']) }}</span></p><i style="--v:{{ round($row['ms_30'] / $t['top'][0]['ms_30'], 4) }}"></i><span class="i-soft">{{ __(':count plays', ['count' => $row['plays_30']]) }}@if ($row['compared']), {{ StatsTrends::trendText($row['trend']) }}@endif</span></li>@endforeach</ul>
            @else<p>{{ __('Nothing watched in 30 days') }}</p>@endif
        </section>
        <section class="i-card">
            <h2>{{ __('Watching more') }}</h2>
            <p class="i-soft">{{ __('An hour or more in the last 30 days, and at least twice as much as before') }}</p>
            @if (!$t['compared'])<p>{{ $notCompared }}</p>
            @elseif (!$t['more'])<p>{{ __('Nobody yet') }}</p>
            @else<div class="i-scroll" tabindex="0" role="region" aria-label="{{ __('Watching more') }}"><table><thead><tr><th scope="col">{{ __('Customer') }}</th><th scope="col" class="is-n">{{ __('Before') }}</th><th scope="col" class="is-n">{{ __('Now') }}</th></tr></thead>
                <tbody>@foreach ($t['more'] as $row)<tr><td><a href="{{ $link($row) }}" wire:navigate>{{ $row['name'] }}</a></td><td class="is-n">{{ StatsTrends::duration($row['ms_before']) }}</td><td class="is-n">{{ StatsTrends::duration($row['ms_30']) }}</td></tr>@endforeach</tbody></table></div>@endif
        </section>
        </div>
    </div>
    <p class="i-soft">{{ $from }}</p>
</div>
