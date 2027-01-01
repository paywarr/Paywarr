{{-- The media servers beside each other, and what one of them is used for. --}}
@php
    use Paymenter\Extensions\Others\PaywarrStats\Admin\Pages\StatsCustomers;
    use Paymenter\Extensions\Others\PaywarrStats\Admin\Pages\StatsServers;
    use Paymenter\Extensions\Servers\Paywarr\Admin\Report;
    $time = StatsServers::duration(...);
    $share = fn (?int $percent) => $percent === null ? __('Unknown') : $percent . '%';
@endphp
<div class="pw-in">
    @if ($server)
        <div class="i-bar">{{ Report::part('period', ['periods' => $periods, 'chosen' => $days, 'call' => 'period']) }}</div>
        <section class="i-card i-stage">
            {{ Report::part('tabs', ['tabs' => $tabs, 'chosen' => $server['name'], 'call' => 'show', 'label' => __('Media server')]) }}
            {{ Report::part('chart', ['chart' => $chart, 'label' => __('Watch time') . ', ' . $server['name'], 'head' => [__('When'), __('This period'), __('The period before')]]) }}
            <div class="i-foot"><p class="i-soft">{{ __('Watch time on :server. The figures above and below are for the last 30 days.', ['server' => $server['name']]) }}</p></div>
        </section>

        @if (count($servers) > 1)
            <section class="i-card">
                <h2>{{ __('Side by side') }}</h2>
                <p class="i-soft">{{ __('The last 30 days. Transcoded plays are converted by the server, which is more work for it.') }}</p>
                <div class="i-scroll" tabindex="0" role="region" aria-label="{{ __('Side by side') }}"><table><thead><tr><th scope="col">{{ __('Media server') }}</th><th scope="col" class="is-n">{{ __('Watch time') }}</th><th scope="col" class="is-n">{{ __('Share') }}</th><th scope="col" class="is-n">{{ __('Plays') }}</th><th scope="col" class="is-n">{{ __('Viewers') }}</th><th scope="col" class="is-n">{{ __('Most at once') }}</th><th scope="col" class="is-n">{{ __('Transcoded') }}</th></tr></thead>
                    <tbody>@foreach ($servers as $one)<tr><td><b>{{ $one['name'] }}</b></td><td class="is-n">{{ $time($one['ms']) }}</td><td class="is-n">{{ round(100 * $one['ms'] / $all) }}%</td><td class="is-n">{{ number_format($one['plays']) }}</td><td class="is-n">{{ $one['viewers'] }}</td><td class="is-n">{{ $one['peak']['streams'] }}</td><td class="is-n">{{ $share($one['transcode_share']) }}</td></tr>@endforeach</tbody></table></div>
            </section>
        @endif

        <section class="i-card">
            <h2 style="margin-bottom:1rem">{{ $server['name'] }}</h2>
            <dl class="i-facts">
                <div><dt>{{ __('Kind') }}</dt><dd>{{ ucfirst($server['type'] ?: '?') }}</dd></div>
                <div><dt>{{ __('Viewers') }}</dt><dd>{{ $server['viewers'] }}<small>{{ __(':count customers', ['count' => $server['customers']]) }}</small></dd></div>
                <div><dt>{{ __('Plays') }}</dt><dd>{{ number_format($server['plays']) }}</dd></div>
                <div><dt>{{ __('Most at once') }}</dt><dd>{{ $server['peak']['streams'] }}@if ($server['peak']['at'])<small>{{ date('M j, H:i', $server['peak']['at']) }}</small>@endif</dd></div>
                <div><dt>{{ __('Transcoded') }}</dt><dd>{{ $share($server['transcode_share']) }}<small>{{ __('of its plays') }}</small></dd></div>
            </dl>
        </section>

        <div class="i-two">
            <div class="i-col">
            <section class="i-card"><h2>{{ __('Busiest hours') }}</h2><p class="i-soft">{{ __('Plays started per hour of the day') }}</p>{{ StatsServers::bars($server['hours'], StatsServers::hourLabels()) }}</section>
            <section class="i-card">
                <h2>{{ __('Who watches most') }}</h2>
                <ul class="i-meters">@foreach ($server['top_viewers'] as $viewer)<li><p>@if ($viewer['who'] !== null)<a href="{{ StatsCustomers::getUrl(['customer' => $viewer['who']]) }}" wire:navigate>{{ $viewer['name'] }}</a>@else<span>{{ $viewer['name'] }} <span class="i-soft">{{ __('(no customer)') }}</span></span>@endif<span>{{ $time($viewer['ms']) }}</span></p><i style="--v:{{ round($viewer['ms'] / max(1, $server['top_viewers'][0]['ms']), 4) }}"></i></li>@endforeach</ul>
            </section>
            <section class="i-card">
                <h2>{{ __('Apps') }}</h2>
                <ul class="i-meters">@foreach ($server['apps'] as $app => $plays)<li><p><span>{{ $app }}</span><span>{{ round(100 * $plays / max(1, $server['plays'])) }}%</span></p><i style="--v:{{ round($plays / max(1, $server['plays']), 4) }}"></i><span class="i-soft">{{ __(':count plays', ['count' => $plays]) }}</span></li>@endforeach</ul>
            </section>
            </div>
            <div class="i-col">
            <section class="i-card"><h2>{{ __('Weekdays') }}</h2><p class="i-soft">{{ __('Plays per weekday') }}</p>{{ StatsServers::bars($server['weekdays'], ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']) }}</section>
            <section class="i-card">
                <h2>{{ __('Most watched') }}</h2>
                <div class="i-scroll" tabindex="0" role="region" aria-label="{{ __('Most watched') }}"><table><thead><tr><th scope="col">{{ __('Title') }}</th><th scope="col" class="is-n">{{ __('Plays') }}</th><th scope="col" class="is-n">{{ __('Viewers') }}</th></tr></thead>
                    <tbody>@foreach ($server['titles'] as $title)<tr><td>{{ $title['title'] }}</td><td class="is-n">{{ $title['plays'] }}</td><td class="is-n">{{ $title['viewers'] }}</td></tr>@endforeach</tbody></table></div>
            </section>
            </div>
        </div>
    @endif
    <p class="i-soft">{{ $from }}</p>
</div>
