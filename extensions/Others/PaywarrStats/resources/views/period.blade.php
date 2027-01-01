{{-- What a customer watched in a period. $mine: MyStats::of(), null when nothing could be read. A design may draw it itself as customer/stats-period.
    $parts: which parts, in the order the shop owner chose. $base: the address of My stats. $empty: nothing watched yet. $duration(ms): as words.
    $poster(id): the address of a title's picture, '' when it has none.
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
    @php
        $ids = array_flip(array_keys(array_flip([...array_column($mine['movies']['top'], 'id'), ...array_column($mine['series']['top'], 'id')])));
        $picture = fn (?string $id, string $title, string $class = '') => new \Illuminate\Support\HtmlString('<span class="ps-art ' . $class . '" aria-hidden="true"><span class="ps-letter">' . e(mb_strtoupper(mb_substr(trim($title) ?: '?', 0, 1))) . '</span>'
            . (($src = $poster($id)) !== '' ? '<img loading="lazy" alt="" src="' . e($src) . '" onerror="this.remove()">' : '') . '</span>');
        $clock = fn (int $at) => \Carbon\Carbon::createFromTimestamp($at, config('app.timezone'))->format('H:i');
        $kinds = array_filter(['episode' => [$t('Series'), 1], 'movie' => [$t('Movies'), 2], 'other' => [$t('Other'), 3]], fn ($kind) => $mine['kinds'][$kind] > 0, ARRAY_FILTER_USE_KEY);
        $lead = $mine['top'];
    @endphp
    <div class="ps-now">
        @if($lead && $poster($lead['id']) !== '')<div class="ps-now-back" aria-hidden="true"><img alt="" src="{{ $poster($lead['id']) }}" onerror="this.remove()"></div>@endif
        <div class="ps-choose">
            <nav class="ps-switch" aria-label="{{ $t('Activity period') }}">@foreach([7 => $t('7 days'), 30 => $t('30 days'), 90 => $t('90 days'), 365 => $t('12 months')] as $value => $label)<a href="{{ $url('', ['days' => $value, 'server' => $mine['server']]) }}#ps-period" @if($value === $days) aria-current="true" @endif>{{ $label }}</a>@endforeach</nav>
            @if(count($mine['servers']) > 1)<nav class="ps-switch" aria-label="{{ $t('Server') }}">@foreach(['' => $t('All servers')] + array_combine($mine['servers'], $mine['servers']) as $value => $label)<a href="{{ $url('', ['days' => $days, 'server' => (string) $value]) }}#ps-period" @if((string) $value === $mine['server']) aria-current="true" @endif>{{ $label }}</a>@endforeach</nav>@endif
        </div>
        <div class="ps-now-say">
            <h2>{{ $names[$days] }}</h2>
            <p class="ps-big">{{ $time($total['ms']) }}</p>
            @if($total['plays'])<p class="ps-lead">{{ $times($total['plays']) }}, {{ $total['days'] === 1 ? $t('1 day') : $t(':count days', ['count' => $total['days']]) }}.
                @if($lead && $lead['days'] > 1){{ $t(':title on :count of them.', ['title' => $lead['title'], 'count' => $lead['days']]) }}@endif
                @if($change !== null)<b>{{ $change === 0 ? $t('As much as the period before.') : $t($change > 0 ? ':percent% more than the period before.' : ':percent% less than the period before.', ['percent' => abs($change)]) }}</b>@endif</p>@endif
            @if($mine['best'] && $total['days'] > 1)<p class="ps-muted">{{ $t('Most in a day: :time, :date.', ['time' => $duration($mine['best']['ms']), 'date' => $long($mine['best']['at'])]) }}</p>@endif
        </div>
        @if($lead)<figure class="ps-now-art">{{ $picture($lead['id'], $lead['title']) }}<figcaption>{{ $t('Most watched') }}</figcaption></figure>@endif
    </div>
    @foreach($mine['missing'] as $source)<p class="ps-say">{{ $t(':source can\'t be reached right now, so its plays are missing here.', ['source' => $source]) }}</p>@endforeach
    @if(!$mine['whole'])<p class="ps-say">{{ $t('What you watched is known from :date. Days before it are left open, not counted as nothing.', ['date' => $date($mine['since'], true)]) }}@if($mine['further']) <a class="ps-more" href="{{ $url('/history', ['all' => 1]) }}">{{ $t('Read further back') }}</a>@endif</p>@endif

    {{-- Press a title and only its plays stay lit in the drawing. --}}
    <div x-data="{ pick: null }">
    @if($total['plays'])
    <section class="ps-part">
        <div class="ps-part-top"><h2>{{ $mine['reel'] && $mine['reel']['from'] >= 12 ? $t('Your evenings') : $t('Viewing activity') }}</h2>
            <p class="ps-keys">@foreach($kinds as $kind => [$label, $color])<span style="--k: {{ $color }}" class="ps-kind-{{ $color }}">{{ $label }}, {{ $duration($mine['kinds'][$kind]) }}</span>@endforeach @if($before && !$mine['reel'])<span class="is-before">{{ $t('The period before') }}</span>@endif</p></div>
        @php
            $kindOf = ['episode' => 1, 'movie' => 2, 'other' => 3];
            $go = fn (string $address, string $label) => '<a class="ps-more" href="' . e($address) . '">' . e($label) . '</a>';
            if ($reel = $mine['reel']) {
                // Each day is a column and each play a block, from when it began and as long as it was watched. Past midnight it ends at the edge.
                $hours = 24 - $reel['from']; $every = $hours > 12 ? 6 : 3; $count = count($reel['days']);
                $drawing = '<div class="ps-reel" style="--n: ' . $count . '" aria-hidden="true"><div class="ps-clock">' . implode('', array_map(fn ($hour) => '<span style="--y: ' . round(100 * ($hour - $reel['from']) / $hours, 2) . '%">' . sprintf('%02d:00', $hour % 24) . '</span>', range($reel['from'], 24, $every))) . '</div>'
                    . implode('', array_map(fn ($one) => '<div' . ($one['ms'] === null ? ' class="is-open"' : '') . '>' . implode('', array_map(function ($play) use ($reel, $hours, $kindOf, $ids) {
                        $top = (int) date('G', $play['at']) + (int) date('i', $play['at']) / 60 - $reel['from']; $key = $ids[$play['id']] ?? -1;

                        return '<i class="ps-kind-' . $kindOf[$play['type']] . '" x-bind:class="pick !== null && pick !== ' . $key . ' && \'is-dim\'" style="top: ' . round(100 * $top / $hours, 2) . '%; height: ' . round(100 * min($hours - $top, max(.1, $play['ms'] / 3600000)) / $hours, 2) . '%"></i>';
                    }, $one['plays'])) . '</div>', $reel['days'])) . '<b class="pw-needle"></b></div>';
                $says = array_map(fn ($one, $i) => [$long($one['at']), $time($one['ms']), $mine['chart']['each'] === 1 && ($points[$i]['before'] ?? 0) > 0 ? $t(':time the period before', ['time' => $duration($points[$i]['before'])]) : ''], $reel['days'], array_keys($reel['days']));
                $last = $count - 1; while ($last > 0 && !$reel['days'][$last]['plays']) { $last--; }
                // Beside the drawing: what was on, the day that is read.
                $head = '<div class="ps-evenings">' . implode('', array_map(fn ($one, $i) => !$one['plays'] ? '' : '<div x-show="at === ' . $i . '"' . ($i === $last ? '' : ' style="display: none"') . '><ul>'
                    . implode('', array_map(fn ($play) => '<li>' . $picture($play['id'], $play['show'] !== '' ? $play['show'] : $play['title'], 'is-small') . '<span><b>' . e($play['show'] !== '' ? $play['show'] : $play['title']) . '</b><small>'
                        . e(implode(', ', array_filter([$clock($play['at']), $play['show'] === '' ? '' : ($play['season'] !== null && $play['episode'] !== null ? sprintf('S%02dE%02d', $play['season'], $play['episode']) : $play['title']), $duration($play['ms']), $play['device']]))) . '</small></span></li>', array_slice($one['plays'], 0, 4)))
                    . '</ul>' . $go($url('/history', ['from' => date('Y-m-d', $one['at']), 'to' => date('Y-m-d', $one['at']), 'server' => $mine['server']]), count($one['plays']) > 4 ? $t('See all :count', ['count' => count($one['plays'])]) : $t('See this day')) . '</div>', $reel['days'], array_keys($reel['days']))) . '</div>';
            } else {
                $drawing = '<div class="ps-bars' . ($before ? ' has-before' : '') . '" style="--n: ' . count($points) . '" aria-hidden="true">'
                    . implode('', array_map(fn ($point) => '<span' . ($point['ms'] === null ? ' class="is-open"' : '') . '>' . implode('', array_map(fn ($ms, $kind) => $ms > 0 ? '<i class="ps-kind-' . $kindOf[$kind] . '" style="--h: ' . round(100 * $ms / $most, 1) . '%"></i>' : '', $point['kinds'], array_keys($point['kinds'])))
                        . (($point['before'] ?? 0) > 0 ? '<u style="--h: ' . round(100 * $point['before'] / $most, 1) . '%"></u>' : '') . '</span>', $points))
                    . '<b class="pw-needle"></b></div>';
                $says = array_map(fn ($point) => [$date($point['from']) . ' – ' . $date($point['to']), $time($point['ms']), ($point['before'] ?? 0) > 0 ? $t(':time the period before', ['time' => $duration($point['before'])]) : ''], $points);
                $last = count($says) - 1;
                // The week that is read opens its own plays.
                $open = array_map(fn ($point) => $url('/history', ['from' => date('Y-m-d', $point['from']), 'to' => date('Y-m-d', $point['to']), 'server' => $mine['server']]), $points);
                $head = '<a class="ps-more" href="' . e(end($open)) . '" x-bind:href="' . e(json_encode($open)) . '[at]">' . e($t('See this week')) . '</a>';
            }
        @endphp
        <div class="{{ $reel ? 'ps-beside' : '' }}">{{ $read($t('Viewing activity'), $says, $last, null, $drawing, true, $head) }}</div>
        <p class="ps-foot-line"><a class="ps-more" href="{{ $url('/history', $span) }}">{{ $t('See these plays') }}</a></p>
    </section>
    @endif

    @php
        $shelf = []; foreach (['movies' => 'movie', 'series' => 'episode'] as $part => $kind) { foreach (in_array($part, $parts, true) ? $mine[$part]['top'] : [] as $one) { $shelf[] = ['kind' => $kind] + $one; } }
        usort($shelf, fn ($a, $b) => [$b['ms'], $a['title']] <=> [$a['ms'], $b['title']]);
        $shown = array_filter(['movies' => 'movie', 'series' => 'episode'], fn ($part) => in_array($part, $parts, true) && $mine[$part]['total'], ARRAY_FILTER_USE_KEY);
    @endphp
    @if($shelf)
    <section class="ps-part">
        <div class="ps-part-top"><h2>{{ $t('What you watched') }}</h2>@if($mine['reel'])<p class="ps-muted">{{ $t('Press a poster to see when it was on.') }}</p>@endif</div>
        <ol class="ps-shelf" tabindex="0" aria-label="{{ $t('What you watched') }}">@foreach($shelf as $one)<li style="--g: {{ round(max(.45, sqrt($one['ms'] / max(1, $shelf[0]['ms']))), 2) }}">
            @if($mine['reel'])<button type="button" aria-pressed="false" x-on:click="pick = pick === {{ $ids[$one['id']] }} ? null : {{ $ids[$one['id']] }}" x-bind:aria-pressed="pick === {{ $ids[$one['id']] }}" aria-label="{{ $t('Show when :title was on', ['title' => $one['title']]) }}">{{ $picture($one['id'], $one['title']) }}</button>@else{{ $picture($one['id'], $one['title']) }}@endif
            <a href="{{ $url('/history', ['q' => $one['title'], 'kind' => $one['kind']] + $span) }}"><b>{{ $one['title'] }}@if($one['year']) ({{ $one['year'] }})@endif</b><span>{{ $time($one['ms']) }}</span><small>{{ $one['kind'] === 'episode' ? ($one['episodes'] === 1 ? $t('1 episode') : $t(':count episodes', ['count' => $one['episodes']])) : $times($one['plays']) }}</small></a></li>@endforeach</ol>
        <p class="ps-foot-line">@foreach($shown as $part => $kind)<a class="ps-more" href="{{ $url('/history', ['kind' => $kind] + $span) }}">{{ $part === 'movies' ? $t('All movies: :count', ['count' => $mine[$part]['total']]) : $t('All series: :count', ['count' => $mine[$part]['total']]) }}</a>@endforeach</p>
    </section>
    @endif
    </div>

    @if(!$total['plays'] && $mine['whole'] && !$mine['missing'])<p class="ps-card ps-note ps-gap">{{ $t('No recorded watch time in this period.') }}</p>@endif
    <div class="ps-grid">
    @foreach($parts as $part)
        {{-- 'movies' and 'series' are the posters above. --}}
        @if($part === 'genres' && $mine['genres'])
        <section class="ps-part"><h2>{{ $t('Genres') }}</h2><ol class="ps-rank">@foreach($mine['genres'] as $one)<li><span>{{ $one['name'] }}</span><small>{{ $times($one['plays']) }}</small><b>{{ $time($one['ms']) }}</b><i style="--w: {{ round(100 * $one['ms'] / max(1, $mine['genres'][0]['ms']), 1) }}%"></i></li>@endforeach</ol></section>
        @elseif($part === 'devices' && $mine['devices'])
        <section class="ps-part"><h2>{{ $t('Where you watch') }}</h2><ol class="ps-rank">@foreach($mine['devices'] as $one)<li><a href="{{ $url('/history', ['device' => $one['name']] + $span) }}"><span>{{ $one['name'] }}</span><small>{{ $times($one['plays']) }}</small><b>{{ $time($one['ms']) }}</b><i style="--w: {{ round(100 * $one['ms'] / max(1, $mine['devices'][0]['ms']), 1) }}%"></i></a></li>@endforeach</ol></section>
        @elseif($part === 'quality' && ($quality = $mine['quality']))
        @php $share = (int) round(100 * $quality['direct'] / ($quality['direct'] + $quality['converted'])); @endphp
        <section class="ps-part"><h2>{{ $t('Picture quality') }}</h2>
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
        <section class="ps-part ps-two"><h2>{{ $t('When you watch') }}</h2>{{ $read($t('By weekday, and the hour you started'), $says, (int) array_search(max($flat), $flat, true), 24, $drawing) }}</section>
        @elseif($part === 'year' && array_filter(array_column($mine['year'], 'ms')))
        @php
            // Drawn as a calendar: a row for each weekday, a column for each week.
            $cells = []; foreach (range(0, 6) as $row) { foreach (range(0, 52) as $col) { $cells[] = $mine['year'][$col * 7 + $row]; } }
            $top = max(1, ...array_map(fn ($cell) => $cell['ms'] ?? 0, $cells));
            $drawing = '<div class="ps-cells ps-year" aria-hidden="true">' . implode('', array_map(fn ($cell) => '<i' . ($cell['ms'] === null ? ' class="is-open"' : '') . ' style="--v: ' . round(($cell['ms'] ?? 0) / $top, 2) . '"></i>', $cells)) . '<b class="pw-needle"></b></div>';
            $says = array_map(fn ($cell) => [$date($cell['at'], true), $cell['at'] > $mine['to'] ? $t('Still to come') : $time($cell['ms'])], $cells);
        @endphp
        @php $tall = max(1, ...array_map(fn ($month) => $month['ms'] ?? 0, $mine['months'])); @endphp
        <section class="ps-part ps-wide"><div class="ps-part-top"><h2>{{ $t('Month by month') }}</h2><p class="ps-muted">{{ $t('The title you watched most, as tall as the month was long.') }}</p></div>
            <ol class="ps-months">@foreach($mine['months'] as $month)@php $name = \Carbon\Carbon::createFromTimestamp($month['at'], config('app.timezone')); @endphp<li style="--h: {{ round(max(.12, ($month['ms'] ?? 0) / $tall), 3) }}"@if($month['ms'] === null) class="is-open"@endif>
                <div>@if($month['top']){{ $picture($month['top']['id'], $month['top']['title']) }}@else<span class="ps-art"></span>@endif</div>
                <b>{{ $month['ms'] === null ? $t('Not known') : ($month['ms'] >= 3600000 ? $t(':count h', ['count' => round($month['ms'] / 3600000)]) : $duration($month['ms'])) }}</b><small>{{ $name->isoFormat('MMM') }}</small>@if($month['top'])<span class="sr-only">{{ $t('Most watched') }}: {{ $month['top']['title'] }}</span>@endif</li>@endforeach</ol></section>
        <section class="ps-part ps-wide"><h2>{{ $t('A year, day by day') }}</h2>{{ $read($t('Each day for a year'), $says, ((int) date('N', $mine['to']) - 1) * 53 + 52, 53, $drawing, false) }}</section>
        @endif
    @endforeach
    </div>
    <p class="ps-muted ps-tiny ps-foot">{{ $t('Only you see this. Read :time, in the shop\'s time zone (:zone).', ['time' => \Carbon\Carbon::createFromTimestamp($mine['at'])->diffForHumans(), 'zone' => config('app.timezone')]) }}</p>
@endif
</section>
