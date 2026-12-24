@props(['rows'])
{{-- The member's subscriptions as lanes in time: four weeks back, nine ahead. Start, end and price are the shop's own records.
     The day is a plain range field that sends nothing; script.js moves the mark and reads the lanes with it. --}}
@php($o = 'paywarr-theme::overview.time.')
@php([$from, $to] = [-28, 63])
@php($x = fn (int $day): float => round(max(0, min(100, ($day - $from) / ($to - $from) * 100)), 2))
@php($day = fn (int $at) => now()->startOfDay()->addDays($at))
<form class="nv-guide" aria-label="{{ __($o . 'title') }}" style="--nv-now: {{ $x(0) }}%; --nv-at: {{ $x(0) }}%"
    data-nv-guide data-first="{{ $from }}" data-days="{{ json_encode(array_map(fn ($at) => Str::ucfirst($day($at)->isoFormat('dddd D MMMM')), range($from, $to))) }}"
    data-left="{{ __($o . 'left') }}" data-left-one="{{ __($o . 'left_one') }}" data-last="{{ __($o . 'last') }}" data-before="{{ __($o . 'before') }}" data-due="{{ __($o . 'due') }}" data-due-one="{{ __($o . 'due_one') }}" data-on="{{ __($o . 'on') }}" data-then="{{ __($o . 'then') }}">
    <div class="nv-weeks" aria-hidden="true">@foreach([-21, -7, 14, 28, 42, 56] as $at)<span style="--nv-a: {{ $x($at) }}%">{{ $day($at)->isoFormat('D MMM') }}</span>@endforeach</div>
    <ul>
        @foreach($rows as $row)
        @php($open = $row['days'] === null)
        @php($end = $open ? 100 : $x($row['days']))
        {{-- Paid for more than one period ahead: the lane is lit from today. --}}
        @php($start = $row['length'] ? min(0, $row['days'] - $row['length']) : null)
        <li class="nv-lane" @unless($open) data-nv-lane data-to="{{ $row['days'] }}" data-until="{{ $row['renews'] }}" @if($start !== null) data-from="{{ $start }}" @endif @endunless style="--nv-a: {{ $start === null ? 0 : $x($start) }}%; --nv-b: {{ $end }}%; --nv-k: {{ $loop->index }}">
            <a class="nv-who" href="{{ $row['url'] }}" wire:navigate><b>{{ $row['title'] }}</b><small data-nv-left>{{ $open ? __($o . 'open') : ($row['days'] === 0 ? __($o . 'last') : ($row['days'] === 1 ? __($o . 'left_one') : __($o . 'left', ['count' => $row['days']]))) }}</small></a>
            <div class="nv-track">
                <span @class(['nv-run', 'is-on' => $open || $row['days'] >= $to])><i data-nv-strands="{{ $row['product'] }}"></i></span>
                <span @class(['nv-stop', 'is-in' => $end > 82, 'is-soon' => !$open && $row['days'] < 8])>{{ $row['price'] }}</span>
            </div>
        </li>
        @endforeach
    </ul>
    <div class="nv-mark" aria-hidden="true"><i></i><i></i></div>
    <input class="nv-day" type="range" min="{{ $from }}" max="{{ $to }}" value="0" autocomplete="off" aria-label="{{ __($o . 'day') }}">
    <button class="nv-today" type="reset" hidden>{{ __($o . 'back') }}</button>
</form>
