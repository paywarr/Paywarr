{{-- What needs a person, one chart for every figure, and what stands behind it. Colours come from the admin, in light and dark. --}}
@php
    $tone = fn (?int $change) => $change === null ? '' : ($change > 0 ? '+' : '') . $change . ' %';
    $weekdays = array_map(fn ($day) => \Carbon\Carbon::parse('2024-01-01')->addDays($day)->translatedFormat('D'), range(0, 6));
@endphp
<div class="pw-in">
    <style>
        .pw-in{--i-card:var(--c-paper,var(--studio-panel,#fff));--i-line:color-mix(in srgb,currentColor 14%,transparent);--i-soft:color-mix(in srgb,currentColor 70%,var(--i-card));--i-well:color-mix(in srgb,currentColor 5%,var(--i-card));--i-a:var(--primary-600);--i-chart:var(--pw-chart-1,var(--i-a));--i-good:#0b6b4a;--i-bad:#a92a22;display:grid;gap:1.25rem;font-variant-numeric:tabular-nums}
        .dark .pw-in{--i-card:var(--c-paper,var(--studio-panel,#18181b));--i-a:var(--primary-400);--i-chart:var(--pw-chart-1,var(--i-a));--i-good:#6fd9ad;--i-bad:#ff9d94}
        .pw-in>*,.pw-in .i-two>*{min-width:0}
        .pw-in h2{font-size:1.05rem;font-weight:650;line-height:1.3}
        .pw-in p{margin:0}.pw-in ul,.pw-in ol{margin:0;padding:0;list-style:none}
        .pw-in .i-soft{color:var(--i-soft);font-size:.9rem}
        .pw-in .i-card{background:var(--i-card);border:1px solid var(--i-line);border-radius:.9rem;padding:1.25rem 1.4rem}
        .pw-in .i-bar{display:flex;flex-wrap:wrap;gap:.75rem;align-items:center}
        .pw-in .i-seg{display:inline-flex;border:1px solid var(--i-line);border-radius:.7rem;background:var(--i-well);padding:3px}
        .pw-in .i-seg button{min-height:2.5rem;padding:0 .9rem;border-radius:.5rem;font-weight:600;color:var(--i-soft)}
        .pw-in .i-seg [aria-pressed=true]{background:var(--i-card);color:inherit;box-shadow:0 0 0 1px var(--i-line)}
        .pw-in label{display:inline-flex;align-items:center;gap:.5rem;min-height:2.75rem}
        .pw-in select{min-height:2.75rem;max-width:14rem;border:1px solid var(--i-line);border-radius:.6rem;background-color:var(--i-card);color:inherit;padding:0 2.25rem 0 .8rem;background-position:right .6rem center}
        .pw-in :focus-visible{outline:2px solid var(--i-a);outline-offset:2px}
        .pw-in .i-needs li{display:grid;grid-template-columns:.5rem minmax(0,1fr) auto;gap:.9rem;align-items:center;padding:.8rem 0;border-top:1px solid var(--i-line)}
        .pw-in .i-needs li:last-child{padding-bottom:0}.pw-in .i-needs h2{margin-bottom:.8rem}
        .pw-in .i-needs li::before{content:"";width:.5rem;height:.5rem;border-radius:50%;background:var(--i-soft)}
        .pw-in .i-needs li[data-tone=bad]::before{background:var(--i-bad)}.pw-in .i-needs li[data-tone=warn]::before,.pw-in .i-needs li[data-tone=ask]::before{background:var(--i-a)}
        .pw-in .i-needs b{display:block;font-weight:600;overflow-wrap:anywhere}
        .pw-in .i-go{display:inline-flex;align-items:center;min-height:2.75rem;font-weight:600;color:var(--i-a);text-underline-offset:.2em}.pw-in .i-go:hover{text-decoration:underline}
        .pw-in .i-main{display:grid;grid-template-columns:17rem minmax(0,1fr);padding:0;overflow:hidden}
        .pw-in .i-pick{background:var(--i-well);border-inline-end:1px solid var(--i-line);padding:.5rem}
        .pw-in .i-pick button{display:grid;grid-template-columns:minmax(0,1fr) 4.5rem;gap:.1rem .8rem;align-items:center;width:100%;min-height:4.25rem;padding:.6rem .8rem;border-radius:.6rem;text-align:start}
        .pw-in .i-pick button:hover{background:color-mix(in srgb,var(--i-card) 60%,transparent)}
        .pw-in .i-pick [aria-pressed=true]{background:var(--i-card);box-shadow:inset 3px 0 0 var(--i-a),0 0 0 1px var(--i-line)}
        .pw-in .i-pick span{font-size:.85rem;color:var(--i-soft)}.pw-in .i-pick strong{font-size:1.1rem;font-weight:650;overflow-wrap:anywhere}
        .pw-in .i-pick small{display:block;font-size:.78rem;font-weight:400;color:var(--i-soft)}.pw-in .i-pick svg{grid-column:2;grid-row:1/3;width:4.5rem;height:2rem;overflow:visible}
        .pw-in path{fill:none;stroke:var(--i-soft);stroke-width:1.75;vector-effect:non-scaling-stroke;stroke-linejoin:round;stroke-linecap:round}
        .pw-in [aria-pressed=true] path{stroke:var(--i-chart)}
        .pw-in .i-panel{padding:1.25rem 1.5rem}
        .pw-in .i-read{display:flex;flex-wrap:wrap;gap:.1rem 1rem;align-items:baseline;min-height:2.2rem}.pw-in .i-read b{font-size:1.5rem;font-weight:650}
        .pw-in .i-plot{position:relative;height:17rem;margin:1.2rem 0 0 4.75rem;cursor:crosshair;touch-action:pan-y}
        .pw-in .i-plot svg{position:absolute;inset:0;width:100%;height:100%;overflow:visible}
        .pw-in .i-plot .is-area{fill:color-mix(in srgb,var(--i-chart) 11%,transparent);stroke:none}.pw-in .i-plot .is-line{stroke:var(--i-chart);stroke-width:2.25}.pw-in .i-plot .is-before{stroke-dasharray:4 5}
        .pw-in .i-grid{position:absolute;inset-inline:0;border-top:1px solid var(--i-line)}.pw-in .i-grid span{position:absolute;inset-inline-end:100%;margin-inline-end:.6rem;top:-.65rem;font-size:.8rem;color:var(--i-soft);white-space:nowrap}
        .pw-in .i-gap{position:absolute;inset-block:0;background:repeating-linear-gradient(-45deg,var(--i-line) 0 1px,transparent 1px 7px)}
        .pw-in .i-gap b{position:absolute;top:.5rem;left:50%;transform:translateX(-50%);padding:.1rem .5rem;border-radius:.4rem;background:var(--i-card);font-size:.8rem;font-weight:600;white-space:nowrap}
        .pw-in .i-at{position:absolute;inset-block:0;width:1px;background:currentColor;pointer-events:none}.pw-in .i-at::after{content:"";position:absolute;top:var(--y);left:-5px;width:11px;height:11px;margin-top:-5px;border-radius:50%;background:var(--i-chart);box-shadow:0 0 0 3px var(--i-card);display:var(--dot)}
        .pw-in .i-axis{position:relative;height:1.8rem;margin-left:4.75rem;font-size:.8rem;color:var(--i-soft)}.pw-in .i-axis span{position:absolute;top:.5rem;transform:translateX(-50%);white-space:nowrap}.pw-in .i-axis span:first-child{transform:none}.pw-in .i-axis span:last-child{transform:translateX(-100%)}
        .pw-in .i-means{display:flex;flex-wrap:wrap;justify-content:space-between;gap:.25rem 1.5rem;align-items:center;border-top:1px solid var(--i-line);margin-top:1rem;padding-top:.6rem}.pw-in .i-means p{max-width:70ch}
        .pw-in .is-up{color:var(--i-good)}.pw-in .is-down{color:var(--i-bad)}
        .pw-in .i-two{display:grid;gap:1.25rem;grid-template-columns:repeat(2,minmax(0,1fr))}.pw-in .i-two h2+p{margin:.15rem 0 1rem}
        .pw-in .i-bars{display:flex;align-items:end;gap:2px;height:8rem;border-bottom:1px solid var(--i-soft);touch-action:pan-y}.pw-in .i-bars i{flex:1;min-width:0;height:100%;display:flex;align-items:end}.pw-in .i-bars i::before{content:"";width:100%;height:calc(var(--h)*100%);border-radius:2px 2px 0 0;background:var(--i-chart)}.pw-in .i-bars i.is-on{background:var(--i-line)}
        .pw-in table{width:100%;border-collapse:collapse;font-size:.92rem}.pw-in th{font-weight:600;color:var(--i-soft);text-align:start}.pw-in th,.pw-in td{padding:.6rem .8rem .6rem 0;border-bottom:1px solid var(--i-line);vertical-align:top}.pw-in tr:last-child>*{border-bottom:0}.pw-in .is-n{text-align:end}.pw-in .i-scroll{overflow-x:auto}
        .pw-in .i-steps li{display:flex;justify-content:space-between;gap:1rem;padding:.5rem 0;border-bottom:1px solid var(--i-line)}.pw-in .i-steps li:last-child{border:0}
        .pw-in .i-busy{display:grid;grid-template-columns:2.6rem repeat(8,minmax(0,1fr));gap:3px;font-size:.8rem;color:var(--i-soft)}.pw-in .i-busy i{height:1.6rem;border-radius:.3rem;background:color-mix(in srgb,var(--i-chart) calc(var(--v)*85% + 8%),var(--i-card))}.pw-in .i-busy i[data-few]{background:repeating-linear-gradient(-45deg,var(--i-line) 0 1px,transparent 1px 5px)}
        @media(max-width:64rem){.pw-in .i-two{grid-template-columns:minmax(0,1fr)}.pw-in .i-main{grid-template-columns:minmax(0,1fr)}.pw-in .i-pick{display:flex;gap:.4rem;overflow-x:auto;border-inline-end:0;border-bottom:1px solid var(--i-line)}.pw-in .i-pick button{flex:0 0 12.5rem}}
        @media(max-width:40rem){.pw-in .i-card{padding:1rem}.pw-in .i-main{padding:0}.pw-in .i-panel{padding:1rem}.pw-in .i-plot,.pw-in .i-axis{margin-left:0}.pw-in .i-plot{height:14rem;margin-top:2rem}.pw-in .i-grid span{inset-inline:0 auto;top:-1.25rem}.pw-in .i-needs li{grid-template-columns:.5rem minmax(0,1fr)}.pw-in .i-needs .i-go{grid-column:2;margin-top:-.6rem}}
    </style>

    <div class="i-bar">
        <div class="i-seg" role="group" aria-label="{{ __('Period') }}">
            @foreach ([30 => __('30 days'), 90 => __('90 days'), 365 => __('12 months')] as $length => $text)
                <button type="button" wire:click="period({{ $length }})" aria-pressed="{{ $days === $length ? 'true' : 'false' }}">{{ $text }}</button>
            @endforeach
        </div>
        @if (count($currencies) > 1)
            <label>{{ __('Currency') }} <select wire:model.live="currency">@foreach ($currencies as $code)<option value="{{ $code }}" @selected($code === $currency)>{{ $code }}</option>@endforeach</select></label>
        @endif
        @if (count($servers) > 1)
            <label>{{ __('Media server') }} <select wire:model.live="server"><option value="">{{ __('All') }}</option>@foreach ($servers as $id => $name)<option value="{{ $id }}" @selected($id === $server)>{{ $name }}</option>@endforeach</select></label>
        @endif
        <label><input type="checkbox" wire:model.live="compare"> {{ __('Compare with the period before') }}</label>
    </div>

    @if (!$on)<p class="i-card">{{ __('Counting is switched off, so days are missing from now on. Turn it on under What is counted.') }}</p>@endif

    @if ($needs)
        <section class="i-card i-needs">
            <h2>{{ __('Needs a person') }}</h2>
            <ul>@foreach ($needs as $item)
                <li data-tone="{{ $item['tone'] }}"><div><b>{{ $item['title'] }}</b><span class="i-soft">{{ $item['text'] }}</span></div><a class="i-go" href="{{ $item['url'] }}" wire:navigate>{{ $item['action'] }}</a></li>
            @endforeach</ul>
            @if ($waiting > count($needs) && \Illuminate\Support\Facades\Route::has('filament.admin.pages.waiting'))<p class="i-soft"><a class="i-go" href="{{ route('filament.admin.pages.waiting') }}" wire:navigate>{{ __('See all :count', ['count' => $waiting]) }}</a></p>@endif
        </section>
    @endif

    @if ($chart)
        <section class="i-card i-main">
            <div class="i-pick" role="group" aria-label="{{ __('Figure') }}">
                @foreach ($cards as $key => $card)
                    <button type="button" wire:click="show('{{ $key }}')" aria-pressed="{{ $key === $figure ? 'true' : 'false' }}"><span>{{ __($card['label']) }}</span><strong>{{ $card['value'] }}@if ($card['counted'])<small>{{ $card['counted'] }}</small>@endif</strong><svg viewBox="0 0 {{ $card['n'] }} 100" preserveAspectRatio="none" aria-hidden="true"><path d="{{ $card['line'] }}"/></svg></button>
                @endforeach
            </div>
            <div class="i-panel" wire:key="{{ "$figure-$days-$currency-$server-" . (int) ($chart['before'] !== '') }}"
                x-data="{ at: null, p: {{ \Illuminate\Support\Js::from($chart['points']) }}, go(e) { const b = e.currentTarget.getBoundingClientRect(); this.at = Math.max(0, Math.min(this.p.length - 1, Math.floor((e.clientX - b.left) / b.width * this.p.length))) }, by(n) { this.at = Math.max(0, Math.min(this.p.length - 1, (this.at ?? this.p.length - 1) + n)) } }">
                <h2>{{ __($chart['label']) }}</h2>
                <div class="i-read">
                    <b x-text="at === null ? {{ \Illuminate\Support\Js::from($cards[$figure]['value']) }} : p[at][1]">{{ $cards[$figure]['value'] }}</b>
                    <span class="i-soft" x-show="at !== null" x-cloak x-text="at === null ? '' : p[at][0] + (p[at][2] ? ', {{ __('the period before') }}: ' + p[at][2] : '')"></span>
                    <span class="i-soft" x-show="at === null">
                        @if ($cards[$figure]['change'] !== null)<strong class="{{ $figure === 'unpaid' ? '' : ($cards[$figure]['change'] < 0 ? 'is-down' : 'is-up') }}">{{ $tone($cards[$figure]['change']) }}</strong> {{ __('against the :count days before', ['count' => $days]) }}
                        @elseif ($chart['counted'] < $chart['n']){{ __(':counted of :all days counted, so it is not compared', ['counted' => $chart['counted'], 'all' => $chart['n']]) }}
                        @else{{ __('The period before was not counted in full') }}@endif
                    </span>
                </div>
                <div class="i-plot" role="slider" tabindex="0" aria-label="{{ __(':figure, day by day', ['figure' => __($chart['label'])]) }}" aria-valuemin="1" aria-valuemax="{{ $chart['n'] }}" aria-valuenow="{{ $chart['n'] }}"
                    x-bind:aria-valuenow="(at ?? p.length - 1) + 1" x-bind:aria-valuetext="p[at ?? p.length - 1].slice(0, 2).join(': ')"
                    x-on:pointermove="go($event)" x-on:pointerdown="go($event)" x-on:pointerleave="at = null" x-on:blur="at = null"
                    x-on:keydown.left.prevent="by(-1)" x-on:keydown.right.prevent="by(1)" x-on:keydown.page-down.prevent="by(-7)" x-on:keydown.page-up.prevent="by(7)" x-on:keydown.home.prevent="at = 0" x-on:keydown.end.prevent="at = p.length - 1">
                    @foreach ($chart['scale'] as $i => $text)<div class="i-grid" style="top:{{ $i * 50 }}%"><span>{{ $text }}</span></div>@endforeach
                    @foreach ($chart['gaps'] as [$from, $to])<div class="i-gap" style="left:{{ round($from / $chart['n'] * 100, 3) }}%;width:{{ round(($to - $from + 1) / $chart['n'] * 100, 3) }}%">@if (($to - $from + 1) / $chart['n'] > .3)<b>{{ __('Not counted') }}</b>@endif</div>@endforeach
                    <svg viewBox="0 0 {{ $chart['n'] }} 100" preserveAspectRatio="none" aria-hidden="true"><path class="is-area" d="{{ $chart['area'] }}"/><path class="is-before" d="{{ $chart['before'] }}"/><path class="is-line" @if ($chart['n'] > 90) style="stroke-width:1.4" @endif d="{{ $chart['line'] }}"/></svg>
                    <div class="i-at" x-show="at !== null" x-cloak x-bind:style="at === null ? '' : `left:${(at + .5) / p.length * 100}%;--y:${p[at][3] ?? 0}%;--dot:${p[at][3] === null ? 'none' : 'block'}`"></div>
                </div>
                <div class="i-axis" aria-hidden="true">@foreach ($chart['axis'] as [$i, $text])<span style="left:{{ round($i / max(1, $chart['n'] - 1) * 100, 2) }}%">{{ $text }}</span>@endforeach</div>
                <div class="i-means"><p class="i-soft">{{ __($chart['means']) }}@if ($chart['before'] !== '') {{ __('The dashed line is the period before.') }}@endif</p>@if ($chart['more'])<a class="i-go" href="{{ $chart['more'][0] }}" wire:navigate>{{ __($chart['more'][1]) }}</a>@endif</div>
            </div>
        </section>
    @endif

    <div class="i-two">
        @if ($expected)
            <section class="i-card" wire:key="expected-{{ $currency }}" x-data="{ at: null, p: {{ \Illuminate\Support\Js::from(array_map(fn ($bar) => $bar[0] . ': ' . $bar[1], $expected['bars'])) }} }">
                <h2>{{ __('Expected in the next 30 days') }}</h2>
                <p class="i-soft" x-text="at === null ? {{ \Illuminate\Support\Js::from(__(':total from subscriptions that renew. Not promised: customers can still leave.', ['total' => $expected['total']])) }} : p[at]">{{ __(':total from subscriptions that renew. Not promised: customers can still leave.', ['total' => $expected['total']]) }}</p>
                <div class="i-bars" role="slider" tabindex="0" aria-label="{{ __('Expected in the next 30 days') }}" aria-valuemin="1" aria-valuemax="30" aria-valuenow="1" x-bind:aria-valuenow="(at ?? 0) + 1" x-bind:aria-valuetext="p[at ?? 0]"
                    x-on:pointerleave="at = null" x-on:blur="at = null" x-on:keydown.left.prevent="at = Math.max(0, (at ?? 0) - 1)" x-on:keydown.right.prevent="at = at === null ? 0 : Math.min(29, at + 1)">
                    @foreach ($expected['bars'] as $i => $bar)<i style="--h:{{ $bar[2] }}" x-on:pointerenter="at = {{ $i }}" x-on:pointerdown="at = {{ $i }}" x-bind:class="at === {{ $i }} && 'is-on'"></i>@endforeach
                </div>
            </section>
        @endif
        @if ($months !== null)
            <section class="i-card">
                <h2>{{ __('Who stayed, came and left') }}</h2>
                <p class="i-soft">{{ __('Customers with an active subscription on the first of each month and the next.') }}</p>
                @if ($months)
                    <div class="i-scroll" tabindex="0" role="region" aria-label="{{ __('Who stayed, came and left') }}"><table><thead><tr><th scope="col">{{ __('Month') }}</th><th scope="col" class="is-n">{{ __('At the start') }}</th><th scope="col" class="is-n">{{ __('Left') }}</th><th scope="col" class="is-n">{{ __('Came') }}</th><th scope="col" class="is-n">{{ __('Stayed') }}</th></tr></thead>
                        <tbody>@foreach ($months as $row)<tr><td>{{ $row['month'] }}</td><td class="is-n">{{ $row['start'] }}</td><td class="is-n">{{ $row['left'] }}</td><td class="is-n">{{ $row['came'] }}</td><td class="is-n">{{ $row['stayed'] === null ? '—' : $row['stayed'] . ' %' }}</td></tr>@endforeach</tbody></table></div>
                @else
                    <p>{{ __('The first month shows when two firsts of a month have been counted. Earlier months are not guessed.') }}</p>
                @endif
            </section>
        @endif
        @if ($steps)
            <section class="i-card">
                <h2>{{ __('Requests now') }}</h2>
                <p class="i-soft">{{ __('Read :when.', ['when' => \Carbon\Carbon::createFromTimestamp($steps['at'])->diffForHumans()]) }}</p>
                @if (count($steps) === 2)<p>{{ __('Nothing is asked for.') }}</p>@endif
                <ul class="i-steps">@foreach ($stages as $key => $name)@if (!empty($steps[$key]))<li><span>{{ __($name) }}</span><b>{{ $steps[$key] }}</b></li>@endif @endforeach</ul>
                @if (\Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrMediaOperations::canAccess())<a class="i-go" href="{{ \Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrMediaOperations::getUrl() }}" wire:navigate>{{ __('See the requests') }}</a>@endif
            </section>
        @endif
        @if ($watches)
            <section class="i-card">
                <h2>{{ __('When the servers are busy') }}</h2>
                @if ($busy && $busy['since'])
                    @php $most = max(0.01, ...array_map(fn ($row) => max(array_map(floatval(...), $row)), array_values($busy['grid']))); @endphp
                    <p class="i-soft">{{ __('Hours watched since :day, by when the play began.', ['day' => \Carbon\Carbon::createFromTimestamp($busy['since'], config('app.timezone'))->translatedFormat('j M')]) }} @if (!$busy['whole']){{ __('Only the latest 3,000 plays are read.') }}@endif {{ __('Striped: fewer than five people.') }}</p>
                    <div class="i-busy" role="img" aria-label="{{ __('Hours watched by weekday and time of day') }}"><span></span>@foreach (range(0, 21, 3) as $hour)<span>{{ sprintf('%02d', $hour) }}</span>@endforeach
                        @foreach ($busy['grid'] as $weekday => $row)<span>{{ $weekdays[$weekday - 1] }}</span>@foreach ($row as $part => $hours)<i @if ($hours === null) data-few @else style="--v:{{ round($hours / $most, 3) }}" @endif title="{{ $weekdays[$weekday - 1] }} {{ sprintf('%02d–%02d', $part * 3, $part * 3 + 3) }}: {{ $hours === null ? __('fewer than five people') : __(':count h', ['count' => number_format($hours, 1)]) }}"></i>@endforeach @endforeach
                    </div>
                @else
                    <p class="i-soft">{{ $busy ? __('Nothing was watched in the last 30 days.') : __('Not read yet. It is read within the hour.') }}</p>
                @endif
            </section>
        @endif
    </div>

    <section class="i-card">
        <h2>{{ __('Where the numbers come from') }}</h2>
        <p class="i-soft">{{ __('Totals for each day, kept for :years years. A day nobody could count is a gap, not a zero.', ['years' => $years]) }}</p>
        <div class="i-scroll" tabindex="0" role="region" aria-label="{{ __('Where the numbers come from') }}"><table><thead><tr><th scope="col">{{ __('Figure') }}</th><th scope="col">{{ __('Comes from') }}</th><th scope="col">{{ __('Goes back to') }}</th><th scope="col">{{ __('Last day') }}</th></tr></thead>
            <tbody>@foreach ($record as [$name, $source, $first, $last])<tr><td>{{ __($name) }}</td><td>{{ $source }}</td><td>{{ $first }}</td><td>{{ $last }}</td></tr>@endforeach</tbody></table></div>
    </section>
</div>
