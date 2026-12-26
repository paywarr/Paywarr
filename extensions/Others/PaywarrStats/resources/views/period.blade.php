{{-- What a customer watched in a period. $mine: MyStats::of(), null when nothing could be read. A design may draw it itself as customer/stats-period.
    $parts: which parts, in the order the shop owner chose. $base: the address of My stats. $empty: nothing watched yet. $duration(ms): as words.
    null in $mine is "not known" (say so, or leave the part out), never zero. --}}
@php
    $date = fn (int $at, bool $year = false) => \Carbon\Carbon::createFromTimestamp($at, config('app.timezone'))->isoFormat($year ? 'll' : 'D MMM');
    $long = fn (int $at) => \Carbon\Carbon::createFromTimestamp($at, config('app.timezone'))->isoFormat('dddd D MMMM');
    $time = fn (?int $ms) => $ms === null ? $t('Not known') : ($ms > 0 ? $duration($ms) : $t('Nothing watched'));
    $times = fn (int $plays) => $plays === 1 ? $t('1 play') : $t(':count plays', ['count' => $plays]);
    $url = fn (string $path, array $query) => $base . $path . (($query = http_build_query(array_filter($query, fn ($value) => $value !== '' && $value !== null))) !== '' ? '?' . $query : '');
    // A drawing that pointer, touch and keyboard read point by point, where the design has it; else the drawing and its table.
    $read = function (string $label, array $says, int $at, ?int $cols, string $drawing, bool $table = true, string $head = ''): \Illuminate\Support\HtmlString {
        if (view()->exists('components.scrub') && is_file(base_path('themes/paywarr/data/texts.php'))) {
            require base_path('themes/paywarr/data/texts.php');

            return new \Illuminate\Support\HtmlString(view('components.scrub', ['label' => $label, 'says' => $says, 'at' => $at, 'cols' => $cols, 'head' => new \Illuminate\Support\HtmlString($head), 'table' => $table,
                'slot' => new \Illuminate\Support\HtmlString($drawing), 'attributes' => new \Illuminate\View\ComponentAttributeBag])->render());
        }
        $drawing = str_replace('<b class="pw-needle"></b>', '', $drawing);
        $rows = $table ? implode('', array_map(fn ($row) => '<tr><th scope="row">' . e($row[0]) . '</th><td>' . e(trim($row[1] . ' ' . ($row[2] ?? ''))) . '</td></tr>', $says)) : '';

        return new \Illuminate\Support\HtmlString($drawing . ($rows !== '' ? '<details class="ps-table"><summary>' . e($label) . '</summary><table>' . $rows . '</table></details>' : ''));
    };
@endphp
<section id="ps-period" class="ps-period" aria-label="{{ $t('Your period') }}">
@if($mine === null)
    <p class="ps-card ps-note">{{ $t('Your statistics can\'t be loaded right now. Please try again later.') }}</p>
@elseif(!$empty)
    @php
        $days = $mine['days']; $total = $mine['total']; $before = $mine['before']; $points = $mine['chart']['points'];
        $span = ['from' => date('Y-m-d', $mine['from']), 'to' => date('Y-m-d', $mine['to']), 'server' => $mine['server']];
        $names = [7 => $t('Last 7 days'), 30 => $t('Last 30 days'), 90 => $t('Last 90 days'), 365 => $t('Last 12 months')];
        $change = $before && $before['ms'] > 0 ? (int) round(100 * ($total['ms'] - $before['ms']) / $before['ms']) : null;
        $most = max(1, ...array_map(fn ($point) => max($point['ms'] ?? 0, $point['before'] ?? 0), $points));
    @endphp
    <div class="ps-card">
        <div class="ps-period-top">
            <div>
                <h2>{{ $names[$days] }}</h2>
                <p class="ps-value">{{ $time($total['ms']) }}</p>
                <p class="ps-muted">{{ $times($total['plays']) }}, {{ $total['days'] === 1 ? $t('1 day') : $t(':count days', ['count' => $total['days']]) }}.
                    @if($change !== null){{ $change === 0 ? $t('As much as the period before.') : $t($change > 0 ? ':percent% more than the period before.' : ':percent% less than the period before.', ['percent' => abs($change)]) }}@endif</p>
            </div>
            <div class="ps-choose">
                <nav class="ps-switch" aria-label="{{ $t('Activity period') }}">@foreach([7 => $t('7 days'), 30 => $t('30 days'), 90 => $t('90 days'), 365 => $t('12 months')] as $value => $label)<a href="{{ $url('', ['days' => $value, 'server' => $mine['server']]) }}#ps-period" @if($value === $days) aria-current="true" @endif>{{ $label }}</a>@endforeach</nav>
                @if(count($mine['servers']) > 1)<nav class="ps-switch" aria-label="{{ $t('Server') }}">@foreach(['' => $t('All servers')] + array_combine($mine['servers'], $mine['servers']) as $value => $label)<a href="{{ $url('', ['days' => $days, 'server' => (string) $value]) }}#ps-period" @if((string) $value === $mine['server']) aria-current="true" @endif>{{ $label }}</a>@endforeach</nav>@endif
            </div>
        </div>
        @foreach($mine['missing'] as $source)<p class="ps-say">{{ $t(':source can\'t be reached right now, so its plays are missing here.', ['source' => $source]) }}</p>@endforeach
        @if(!$mine['whole'])<p class="ps-say">{{ $t('What you watched is known from :date. Days before it are left open, not counted as nothing.', ['date' => $date($mine['since'], true)]) }}@if($mine['further']) <a class="ps-more" href="{{ $url('/history', ['all' => 1]) }}">{{ $t('Read further back') }}</a>@endif</p>@endif
        @php
            $drawing = '<div class="ps-bars' . ($before ? ' has-before' : '') . '" style="--n: ' . count($points) . '" aria-hidden="true">'
                . implode('', array_map(fn ($point) => '<span' . ($point['ms'] === null ? ' class="is-open"' : '') . ' style="--h: ' . round(100 * ($point['ms'] ?? 0) / $most, 1) . '%"><i></i>' . ($point['before'] !== null ? '<u style="--h: ' . round(100 * $point['before'] / $most, 1) . '%"></u>' : '') . '</span>', $points))
                . '<b class="pw-needle"></b></div>';
            $says = array_map(fn ($point) => [$mine['chart']['each'] === 1 ? $long($point['from']) : $date($point['from']) . ' – ' . $date($point['to']), $time($point['ms']),
                ($point['before'] ?? 0) > 0 ? $t(':time the period before', ['time' => $duration($point['before'])]) : ''], $points);
        @endphp
        @php
            // The point that is read opens its own plays.
            $open = array_map(fn ($point) => $url('/history', ['from' => date('Y-m-d', $point['from']), 'to' => date('Y-m-d', $point['to']), 'server' => $mine['server']]), $points);
            $head = '<a class="ps-more" href="' . e(end($open)) . '" x-bind:href="' . e(json_encode($open)) . '[at]">' . e($mine['chart']['each'] === 1 ? $t('See this day') : $t('See this week')) . '</a>';
        @endphp
        {{ $read($t('Viewing activity'), $says, count($says) - 1, null, $drawing, true, $head) }}
        <p class="ps-foot-line">@if($before)<span class="ps-key">{{ $t('The period before') }}</span>@endif<a class="ps-more" href="{{ $url('/history', $span) }}">{{ $t('See these plays') }}</a></p>
    </div>

    @if(!$total['plays'] && $mine['whole'] && !$mine['missing'])<p class="ps-card ps-note ps-gap">{{ $t('No recorded watch time in this period.') }}</p>@endif
    <div class="ps-grid">
    @foreach($parts as $part)
        @if(in_array($part, ['movies', 'series'], true) && $mine[$part]['total'])
        @php [$label, $kind] = $part === 'movies' ? [$t('Movies'), 'movie'] : [$t('Series'), 'episode']; @endphp
        <section class="ps-card"><h2>{{ $label }} <small>{{ $mine[$part]['total'] }}</small></h2>
            <ol class="ps-rank">@foreach($mine[$part]['top'] as $one)<li><a href="{{ $url('/history', ['q' => $one['title'], 'kind' => $kind] + $span) }}"><span>{{ $one['title'] }}@if($one['year']) ({{ $one['year'] }})@endif</span><small>{{ $kind === 'episode' ? ($one['episodes'] === 1 ? $t('1 episode') : $t(':count episodes', ['count' => $one['episodes']])) : $times($one['plays']) }}</small><b>{{ $time($one['ms']) }}</b><i style="--w: {{ round(100 * $one['ms'] / max(1, $mine[$part]['top'][0]['ms']), 1) }}%"></i></a></li>@endforeach</ol>
            @if($mine[$part]['total'] > count($mine[$part]['top']))<a class="ps-more" href="{{ $url('/history', ['kind' => $kind] + $span) }}">{{ $t('See all') }}</a>@endif
        </section>
        @elseif($part === 'genres' && $mine['genres'])
        <section class="ps-card"><h2>{{ $t('Genres') }}</h2><ol class="ps-rank">@foreach($mine['genres'] as $one)<li><span>{{ $one['name'] }}</span><small>{{ $times($one['plays']) }}</small><b>{{ $time($one['ms']) }}</b><i style="--w: {{ round(100 * $one['ms'] / max(1, $mine['genres'][0]['ms']), 1) }}%"></i></li>@endforeach</ol></section>
        @elseif($part === 'devices' && $mine['devices'])
        <section class="ps-card"><h2>{{ $t('Where you watch') }}</h2><ol class="ps-rank">@foreach($mine['devices'] as $one)<li><a href="{{ $url('/history', ['device' => $one['name']] + $span) }}"><span>{{ $one['name'] }}</span><small>{{ $times($one['plays']) }}</small><b>{{ $time($one['ms']) }}</b><i style="--w: {{ round(100 * $one['ms'] / max(1, $mine['devices'][0]['ms']), 1) }}%"></i></a></li>@endforeach</ol></section>
        @elseif($part === 'quality' && ($quality = $mine['quality']))
        @php $share = (int) round(100 * $quality['direct'] / ($quality['direct'] + $quality['converted'])); @endphp
        <section class="ps-card"><h2>{{ $t('Picture quality') }}</h2>
            <div class="ps-split" aria-hidden="true"><i style="width: {{ $share }}%"></i></div>
            <p><a href="{{ $url('/history', ['picture' => 'direct'] + $span) }}"><b>{{ $share }}%</b> {{ $t('played as it is') }}</a></p>
            <p><a href="{{ $url('/history', ['picture' => 'converted'] + $span) }}"><b>{{ 100 - $share }}%</b> {{ $t('converted by the server on the way') }}</a></p>
            @if($quality['unknown'])<p class="ps-muted ps-small">{{ $t('Not known for :count plays.', ['count' => $quality['unknown']]) }}</p>@endif
            <a class="ps-more" href="{{ $base }}/playback">{{ $t('Check my playback') }}</a>
        </section>
        @elseif($part === 'hours' && $total['ms'])
        @php
            $flat = array_merge(...$mine['hours']); $top = max(1, ...$flat);
            $week = array_map(fn ($day) => \Carbon\Carbon::create(2024, 1, $day)->isoFormat('dddd'), range(1, 7));
            $drawing = '<div class="ps-cells ps-hours" aria-hidden="true">' . implode('', array_map(fn ($ms) => '<i style="--v: ' . round($ms / $top, 2) . '"></i>', $flat)) . '<b class="pw-needle"></b></div>';
            $says = array_map(fn ($ms, $i) => [$week[intdiv($i, 24)] . ' ' . sprintf('%02d:00', $i % 24), $time($ms)], $flat, array_keys($flat));
        @endphp
        <section class="ps-card ps-two"><h2>{{ $t('When you watch') }}</h2>{{ $read($t('By weekday, and the hour you started'), $says, (int) array_search(max($flat), $flat, true), 24, $drawing) }}</section>
        @elseif($part === 'year' && array_filter(array_column($mine['year'], 'ms')))
        @php
            // Drawn as a calendar: a row for each weekday, a column for each week.
            $cells = []; foreach (range(0, 6) as $row) { foreach (range(0, 52) as $col) { $cells[] = $mine['year'][$col * 7 + $row]; } }
            $top = max(1, ...array_map(fn ($cell) => $cell['ms'] ?? 0, $cells));
            $drawing = '<div class="ps-cells ps-year" aria-hidden="true">' . implode('', array_map(fn ($cell) => '<i' . ($cell['ms'] === null ? ' class="is-open"' : '') . ' style="--v: ' . round(($cell['ms'] ?? 0) / $top, 2) . '"></i>', $cells)) . '<b class="pw-needle"></b></div>';
            $says = array_map(fn ($cell) => [$date($cell['at'], true), $cell['at'] > $mine['to'] ? $t('Still to come') : $time($cell['ms'])], $cells);
        @endphp
        <section class="ps-card ps-wide"><h2>{{ $t('A year, day by day') }}</h2>{{ $read($t('Each day for a year'), $says, ((int) date('N', $mine['to']) - 1) * 53 + 52, 53, $drawing, false) }}</section>
        @endif
    @endforeach
    </div>
    <p class="ps-muted ps-tiny ps-foot">{{ $t('Only you see this. Read :time, in the shop\'s time zone (:zone).', ['time' => \Carbon\Carbon::createFromTimestamp($mine['at'])->diffForHumans(), 'zone' => config('app.timezone')]) }}</p>
@endif
</section>
