@props(['label', 'says', 'at' => 0, 'cols' => null, 'head' => null, 'table' => true, 'round' => false])
{{-- A drawing that can be read point by point: pointer, finger, arrow keys and a screen reader all move the same native slider.
    says: one [title, text, extra] for each point, in order. cols: how many points a row holds, when there are several rows.
    round: the points lie on a circle, clockwise from the top.
    The slot is the drawing; it marks the point with --at, --col and --row (common.css). Without a script the first reading and the table stand. --}}
@php($says = array_map(fn ($row) => array_pad(array_values((array) $row), 3, ''), array_values($says)))
@php($cols ??= max(1, count($says)))
@php($at = max(0, min((int) $at, count($says) - 1)))
@if($says)
<div {{ $attributes->merge(['class' => 'pw-scrub']) }} x-data="{ at: {{ $at }}, says: {{ Js::from($says) }}, cols: {{ $cols }}, rows: {{ (int) ceil(count($says) / $cols) }},
    get now() { return this.says[this.at] },
    @if($round)move(e) { const r = e.currentTarget.getBoundingClientRect(), turn = Math.atan2(e.clientX - r.left - r.width / 2, r.top + r.height / 2 - e.clientY) / (2 * Math.PI); this.at = Math.floor(Math.min(.9999, (turn + 1) % 1) * this.says.length) } }">@else
    move(e) { const r = e.currentTarget.getBoundingClientRect(), rtl = getComputedStyle(e.currentTarget).direction === 'rtl', part = Math.min(.9999, Math.max(0, (e.clientX - r.left) / r.width)); const col = Math.floor((rtl ? 1 - part : part) * this.cols), row = Math.floor(Math.min(.9999, Math.max(0, (e.clientY - r.top) / r.height)) * this.rows); this.at = Math.min(this.says.length - 1, row * this.cols + col) } }">@endif
    <div class="pw-scrub-top">
        <p class="pw-scrub-says"><b x-text="now[0]">{{ $says[$at][0] }}</b> <span x-text="now[1]">{{ $says[$at][1] }}</span> <em x-text="now[2]" x-show="now[2]">{{ $says[$at][2] }}</em></p>
        {{ $head }}
    </div>
    <div class="pw-scrub-body" style="--n: {{ $cols }}; --at: {{ $at }}; --col: {{ $at % $cols }}; --row: {{ intdiv($at, $cols) }}; --rows: {{ (int) ceil(count($says) / $cols) }}" x-bind:style="{ '--at': at, '--col': at % cols, '--row': Math.floor(at / cols) }">
        {{ $slot }}
        <input class="pw-scrub-in" type="range" min="0" max="{{ count($says) - 1 }}" step="1" value="{{ $at }}" autocomplete="off" aria-label="{{ $label }}" aria-valuetext="{{ implode(' ', array_filter($says[$at])) }}"
            x-model.number="at" x-bind:aria-valuetext="now.filter(Boolean).join(' ')" x-on:pointermove="move($event)" x-on:pointerdown="move($event)" x-on:change="$event.target.value = at">
    </div>
    @if($table)
    <details class="pw-scrub-table"><summary>{{ __('paywarr-theme::overview.as_table') }}</summary><div tabindex="0" role="region" aria-label="{{ $label }}"><table><tbody>@foreach($says as $row)<tr><th scope="row">{{ $row[0] }}</th><td>{{ trim($row[1] . ' ' . $row[2]) }}</td></tr>@endforeach</tbody></table></div></details>
    @endif
</div>
@endif
