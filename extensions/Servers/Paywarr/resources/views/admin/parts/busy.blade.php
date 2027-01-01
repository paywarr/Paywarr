{{-- Hours watched by weekday and time of day. $busy: Paywarr::busyHours(). --}}
@php
    $weekdays = array_map(fn ($day) => \Carbon\Carbon::parse('2024-01-01')->addDays($day)->translatedFormat('D'), range(0, 6));
@endphp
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
