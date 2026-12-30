@php($calendar = (require base_path('themes/paywarr/data/calendar.php'))())
@php($media = (require base_path('themes/paywarr/data/media.php'))())
@php($all = ['calendar', 'continue', 'servers', 'activity', 'titles', 'account', 'more'])
@php($chosen = array_values(array_intersect((require base_path('themes/paywarr/data/chosen.php'))('home_parts'), $all)) ?: $all)
@php($parts = in_array('calendar', $chosen, true) ? $chosen : ['calendar', ...$chosen])
@include('dashboard.account-summary')
@include('media.words')
@foreach($parts as $part)
<div class="pd-part" data-pw-block="{{ $part }}">
    @if($part === 'calendar') @include('dashboard.calendar')
    @elseif($part === 'servers') @include('media.servers') <div id="pd-playing"></div>
    @elseif($part === 'account') @include('dashboard.account')
    @elseif($part === 'more') @include('media.community')
    @elseif($part === 'continue') <div id="pd-continue"></div>
    @elseif($part === 'activity') <div id="pd-activity"></div>
    @elseif($part === 'titles') <div id="pd-titles"></div>
    @endif
</div>
@includeWhen($part === 'calendar', 'media.todo')
@endforeach
@include('media.later')
{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.main') !!}<div class="pd-hook">{!! hook('pages.dashboard.paywarr') !!}</div>{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.end') !!}
