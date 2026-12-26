@props(['days', 'from', 'to', 'later' => false])
{{-- Time as a place: a column for each day, today in light. What the shop knows stands on its day; media/more adds the rest to the slots. --}}
<div class="nv-river" tabindex="0" role="region" aria-label="{{ __('paywarr-theme::overview.calendar.title') }}" data-nv-river>
    <ol>
        @foreach(range($from, $to) as $at)
        @php($date = now()->addDays($at))
        <li @class(['nv-d', 'is-now' => $at === 0, 'is-rest' => $date->isWeekend()])>
            <h2>{{ $at === 0 ? Str::ucfirst(__('paywarr-theme::overview.calendar.today')) : Str::ucfirst($date->isoFormat('dddd')) }}<b>{{ $date->isoFormat($date->day === 1 || $at === $from ? 'D MMM' : 'D') }}</b></h2>
            @foreach($days[$at] ?? [] as [$kind, $title, $text, $url])<a class="nv-ev" data-kind="{{ $kind }}" href="{{ $url }}" wire:navigate><b>{{ $title }}</b><span>{{ $text }}</span></a>@endforeach
            @if($later)<div class="nv-slot" id="nv-day-{{ $at }}"></div>@endif
        </li>
        @endforeach
    </ol>
</div>
