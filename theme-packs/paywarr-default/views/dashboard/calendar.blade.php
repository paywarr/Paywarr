{{-- Every subscription on one line of days, whatever it is: a server, a site, a parcel. $calendar: data/calendar.php --}}
@php($c = 'paywarr-theme::overview.calendar.')
@php($watch = collect((require base_path('themes/paywarr/data/media.php'))()['services'])->keyBy(fn ($row) => $row['service']->id))
@php($timed = array_values(array_filter($calendar['rows'], fn ($row) => $row['end'] !== null)))
@if($calendar['rows'])
<section class="pd-card pd-cal" aria-label="{{ __($c . 'title') }}">
    @if($timed)
    <x-scrub class="pd-cal-scrub" :label="__($c . 'title')" :says="$calendar['says']" :at="$calendar['today']" style="--rows-shown: {{ count($calendar['rows']) }}">
        <x-slot:head><a class="pd-btn is-flat" href="{{ route('invoices') }}" wire:navigate>{{ __('paywarr-theme::overview.places.billing') }}</a></x-slot:head>
        <div class="pd-lanes" aria-hidden="true" style="--now: {{ $calendar['now'] }}%">
            @foreach($calendar['rows'] as $row)
            <div class="pd-lane">
                @if($row['end'] === null)<span class="pd-lane-word">{{ $row['state'] }}</span>@endif
                @if($row['far'])<span class="pd-lane-far">{{ $row['state'] }}</span>@endif
                @foreach($row['bars'] as [$kind, $left, $width])<i class="is-{{ $kind }}" style="left: {{ $left }}%; width: {{ $width }}%"></i>@endforeach
                @foreach($row['pins'] as [$left, $kind, $day])<span class="pd-pin" data-kind="{{ $kind }}" style="left: {{ min(94, max(6, $left)) }}%">{{ $kind === 'stops' ? __($c . 'stops') : ($kind === 'ends' ? __($c . 'ends_mark') : $row['price']) }}</span>@endforeach
            </div>
            @endforeach
            <i class="pd-today"></i><i class="pw-needle"></i>
        </div>
    </x-scrub>
    <div class="pd-ticks" aria-hidden="true">@foreach($calendar['ticks'] as [$left, $word])<span style="left: {{ $left }}%">{{ $word }}</span>@endforeach</div>
    @endif
    <ul class="pd-cal-names">
        @foreach($calendar['rows'] as $row)
        @php($mine = $watch[$row['id']] ?? null)
        @php($open = collect($mine['servers'] ?? [])->map(fn ($server) => $server['open'] ?? $server['create'])->filter()->get(0))
        <li>
            <x-calendar-row :row="$row" :media="$mine" />
            @if($row['end'] !== null)<span class="pd-mini" aria-hidden="true">@foreach($row['bars'] as [$kind, $left, $width])@if($kind !== 'next')<i class="is-{{ $kind }}" style="left: {{ $left }}%; width: {{ $width }}%"></i>@endif @endforeach</span>@endif
            @if($row['pay'])
            <a class="pd-btn {{ $row['late'] ? 'is-main' : 'is-flat' }}" href="{{ $row['pay']['url'] }}" wire:navigate>{{ __($c . 'pay', ['amount' => $row['pay']['amount']]) }}</a>
            @elseif($open)
            <a class="pd-btn is-flat" href="{{ $open['url'] }}" target="_blank" rel="noopener" aria-label="{{ $open['label'] }}: {{ $row['name'] }}">{{ __('Open') }}</a>
            @else
            <a class="pd-btn is-flat" href="{{ $row['url'] }}" wire:navigate aria-label="{{ __('Manage') }}: {{ $row['name'] }}">{{ __('Manage') }}</a>
            @endif
        </li>
        @endforeach
    </ul>
    @if($calendar['more'])<a class="pd-link" href="{{ route('services') }}" wire:navigate>{{ __($c . 'more') }}</a>@endif
</section>
@endif
