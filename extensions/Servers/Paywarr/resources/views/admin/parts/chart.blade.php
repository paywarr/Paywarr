{{-- One chart, from Chart::plot(). Read with the mouse, a finger or the arrow keys; the same numbers stand in a table.
     $label what it shows, $head the columns' names (when, value, and before or below zero), $small beside others, $open the page's method for a click.
     $lead (label, value, change, url) heads a chart that stands among others in an x-data with `day`: pointing at one reads that day in all of them. --}}
@php
    $small ??= false; $open ??= null; $chosen ??= null; $lead ??= null;
    $n = $chart['n'];
    $second = $chart['below'] ? 'down' : ($chart['compared'] ? 'before' : null);
@endphp
<div class="i-chart" data-form="{{ $chart['form'] }}" @if ($small) data-small data-scale @endif wire:key="chart-{{ md5($label . json_encode($chart['points'])) }}"
    @if ($lead) x-effect="at = day === null ? null : spot(day)" @endif
    x-data="{ at: null, table: false, p: {{ \Illuminate\Support\Js::from($chart['points']) }}, set(i) { this.at = i === null ? null : Math.max(0, Math.min(this.p.length - 1, i)); @if ($lead) this.day = this.at === null ? null : this.p[this.at].to; @endif }, spot(day) { const i = this.p.findIndex(p => p.key <= day && day <= p.to); return i < 0 ? null : i }, go(e) { const b = e.currentTarget.getBoundingClientRect(); this.set(Math.floor((e.clientX - b.left) / b.width * this.p.length)) }, by(n) { this.set((this.at ?? this.p.length) + n) }, said(i) { const p = this.p[i]; return [p.at, p.say, p.down, p.before ? {{ \Illuminate\Support\Js::from(__('The period before')) }} + ' ' + p.before : null, p.note, ...(p.parts ?? []).map(part => part[1] + ' ' + part[3])].filter(Boolean).join(', ') } }">
    @if ($lead)
        <div class="i-lead"><p><a href="{{ $lead['url'] }}" wire:navigate>{{ $lead['label'] }}</a></p>
            <p><strong x-text="day === null ? {{ \Illuminate\Support\Js::from($lead['value']) }} : (at === null ? {{ \Illuminate\Support\Js::from(__('Not counted')) }} : p[at].say)">{{ $lead['value'] }}</strong>
            <span x-text="day === null || at === null ? {{ \Illuminate\Support\Js::from($lead['change']) }} : [p[at].at, p[at].note].filter(Boolean).join(', ')">{{ $lead['change'] }}</span></p></div>
    @endif
    <div x-show="!table">
        <div class="i-plot @if ($open) is-open @endif @if ($chart['below']) i-both @endif" role="slider" tabindex="0" aria-label="{{ $label }}" aria-valuemin="1" aria-valuemax="{{ $n }}" aria-valuenow="{{ $n }}"
            x-bind:aria-valuenow="(at ?? p.length - 1) + 1" x-bind:aria-valuetext="said(at ?? p.length - 1)"
            x-on:pointermove="go($event)" x-on:pointerdown="go($event)" x-on:pointerleave="set(null)" x-on:blur="set(null)" x-on:keydown.escape="set(null)"
            @if ($open) x-on:click="go($event); $wire.{{ $open }}(p[at].key)" x-on:keydown.enter.prevent="at !== null && $wire.{{ $open }}(p[at].key)" @endif
            x-on:keydown.left.prevent="by(-1)" x-on:keydown.right.prevent="by(1)" x-on:keydown.page-down.prevent="by(-7)" x-on:keydown.page-up.prevent="by(7)" x-on:keydown.home.prevent="set(0)" x-on:keydown.end.prevent="set(p.length - 1)">
            @foreach ($chart['scale'] as $i => $text)<div class="i-grid" style="top:{{ $i * 50 }}%"><span>{{ $text }}</span></div>@endforeach
            @foreach ($chart['gaps'] as [$from, $to])<div class="i-gap" style="left:{{ round($from / $n * 100, 3) }}%;width:{{ round(($to - $from + 1) / $n * 100, 3) }}%">@if (($to - $from + 1) / $n > .3)<b>{{ __('Not counted') }}</b>@endif</div>@endforeach
            @if ($chart['form'] === 'line')
                <svg viewBox="0 0 {{ $n }} 100" preserveAspectRatio="none" aria-hidden="true"><path class="is-area" d="{{ $chart['area'] }}"/><path class="is-before" d="{{ $chart['before'] }}"/><path d="{{ $chart['line'] }}"/></svg>
                <div class="i-at" x-show="at !== null" x-cloak x-bind:style="at === null ? '' : `left:${(at + .5) / p.length * 100}%;--y:${p[at].y ?? 0}%;--dot:${p[at].y === null ? 'none' : 'block'}`"></div>
            @else
                <div class="i-cols">@foreach ($chart['points'] as $i => $point)<i style="--y:{{ $point['y'] ?? 100 }}%@if ($point['parts']);--fill:{{ \Paymenter\Extensions\Servers\Paywarr\Chart::stack($point['parts']) }}@endif @if ($point['was'] !== null);--was:{{ $point['was'] }}%;--is-was:block @endif" @if ($point['y'] === null) data-gap @elseif ($point['y'] >= 100) data-zero @elseif ($point['part']) data-part @endif @if ($chosen !== null && $chosen === $point['key']) data-chosen @endif x-bind:class="at === {{ $i }} && 'is-on'"></i>@endforeach</div>
                @if ($chart['below'])<div class="i-lows">@foreach ($chart['points'] as $point)<i style="--low:{{ $point['low'] ?? 0 }}%"></i>@endforeach</div>@endif
            @endif
            <div class="i-tip" x-show="at !== null" x-cloak x-bind:style="at === null ? '' : `left:${(at + .5) / p.length * 100}%;transform:translateX(${at / p.length > .5 ? 'calc(-100% - 14px)' : '14px'})`">
                <span x-text="p[at]?.at"></span><b x-text="p[at]?.say"></b>
                @if ($second)<span x-show="p[at]?.{{ $second }}" x-text="{{ \Illuminate\Support\Js::from($head[2]) }} + ': ' + p[at]?.{{ $second }}"></span>@endif
                <span x-show="p[at]?.note" x-text="p[at]?.note"></span>
                @if ($chart['points'][0]['parts'] ?? null)<template x-for="part in p[at]?.parts ?? []" x-bind:key="part[1]"><span><i class="i-dot" x-bind:class="'i-' + part[0]"></i><span x-text="part[1] + ': ' + part[3]" style="display:inline"></span></span></template>@endif
            </div>
        </div>
        <div class="i-axis" aria-hidden="true">@foreach ($chart['axis'] as [$i, $text])<span style="{{ $n > 12 && $i === $n - 1 ? 'left:100%;transform:translateX(-100%)' : 'left:' . round(($i + .5) / $n * 100, 2) . '%' }}">{{ $text }}</span>@endforeach</div>
    </div>
    <div class="i-scroll" x-show="table" x-cloak tabindex="0" role="region" aria-label="{{ $label }}">
        <table><thead><tr><th scope="col">{{ $head[0] }}</th><th scope="col" class="is-n">{{ $head[1] }}</th>@if ($second)<th scope="col" class="is-n">{{ $head[2] }}</th>@endif</tr></thead>
            <tbody>@foreach (array_reverse($chart['points']) as $point)<tr><td>{{ $point['at'] }}@if ($point['note']) <span class="i-soft">({{ $point['note'] }})</span>@endif @if ($point['parts'])<br><span class="i-soft">{{ implode(', ', array_map(fn ($part) => $part[1] . ': ' . $part[3], $point['parts'])) }}</span>@endif</td><td class="is-n">{{ $point['say'] }}</td>@if ($second)<td class="is-n">{{ $point[$second] ?? '—' }}</td>@endif</tr>@endforeach</tbody></table>
    </div>
    <div class="i-bar" style="justify-content:space-between;margin-top:.35rem">
        <button type="button" class="i-swap" x-on:click="table = !table" x-text="table ? {{ \Illuminate\Support\Js::from(__('As a chart')) }} : {{ \Illuminate\Support\Js::from(__('As a table')) }}">{{ __('As a table') }}</button>
        @if ($second)<p class="i-key"><span><i></i>{{ $head[1] }}</span><span><i @if ($second === 'before') class="is-dash" @else style="--k:var(--i-2)" @endif></i>{{ $head[2] }}</span></p>@endif
    </div>
</div>
