@php($counts = array_column($days, 'count')) @php($top = max(1, ...$counts))
<div class="c-panel"><h2>{{ __('New customers') }} <b>{{ array_sum($counts) }}</b></h2>
    <div class="c-spark" role="img" aria-label="{{ trans_choice('{0} No new customers|{1} One new customer|[2,*] :count new customers', array_sum($counts)) }}">@foreach ($days as $day)<i style="--h: {{ round($day['count'] / $top, 3) }}; --i: {{ $loop->index }}" title="{{ $day['day']->translatedFormat('j M') }}: {{ $day['count'] }}"></i>@endforeach</div>
    <p class="c-ends"><span>{{ $days[0]['day']->translatedFormat('j M') }}</span><span>{{ __('Today') }}</span></p></div>
